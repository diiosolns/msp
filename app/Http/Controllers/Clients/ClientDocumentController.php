<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Clients\ClientDocument;
use App\Models\Clients\ClientProfile;
use App\Support\TenantAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ClientDocumentController extends Controller
{
    private const DISK = 'local'; // Private disk; do not switch to 'public' for identity documents.
    private const STATUSES = ['pending', 'verified', 'rejected', 'expired'];

    public function __construct(private readonly TenantAccess $access) {}

    /** GET /clients/documents */
    public function index(Request $request): View
    {
        $this->access->manage('clients.view');
        $query = $this->accessibleDocuments()->with('client');

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function (Builder $q) use ($term) {
                $q->where('document_type', 'like', "%{$term}%")
                    ->orWhereHas('client', function (Builder $client) use ($term) {
                        $client->where('client_number', 'like', "%{$term}%")
                            ->orWhere('business_name', 'like', "%{$term}%")
                            ->orWhere('first_name', 'like', "%{$term}%")
                            ->orWhere('last_name', 'like', "%{$term}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $request->validate(['status' => [Rule::in(self::STATUSES)]]);
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('document_type')) {
            $query->where('document_type', trim((string) $request->input('document_type')));
        }
        if ($request->filled('client_id')) {
            $request->validate(['client_id' => ['integer', 'min:1']]);
            $query->where('client_id', $request->integer('client_id'));
        }

        return view('clients.documents.index', [
            'records' => $query->latest('id')->paginate(20)->withQueryString(),
        ]);
    }

    /** GET /clients/documents/create */
    public function create(Request $request): View
    {
        $this->access->manage('clients.create');
        return view('clients.documents.create', [
            'clients' => $this->selectableClients($request->integer('client_id') ?: null),
        ]);
    }

    /** POST /clients/documents */
    public function store(Request $request): RedirectResponse
    {
        $this->access->manage('clients.create');
        $data = $this->validatedData($request, creating: true);
        $upload = $request->file('document_file');
        $number = trim((string) $request->input('document_number', ''));
        $data['tenant_id'] = $this->access->id();
        $data['storage_disk'] = self::DISK;
        $data['document_number_encrypted'] = $number !== '' ? Crypt::encryptString($number) : null;
        $data['verified_by'] = null;
        $data['verified_at'] = null;
        $path = null;

        try {
            $record = DB::transaction(function () use ($data, $upload, &$path) {
                // File location and metadata are server-managed, never supplied by the browser.
                $record = new ClientDocument();
                $record->fill($data);
                $record->storage_path = ''; // Required non-null column, updated before transaction commits.
                $record->save();
                $path = $this->storeFile($upload, $record);
                $record->update([
                    'storage_path' => $path,
                    'mime_type' => $upload->getMimeType(),
                    'file_size' => $upload->getSize(),
                ]);
                return $record;
            });
        } catch (Throwable $e) {
            if ($path !== null) Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        return redirect()->route('clients.documents.show', $record->id)
            ->with('success', 'Client document uploaded successfully.');
    }

    /** GET /clients/documents/{document}; ?download=1 returns a private, authorized download. */
    public function show(Request $request, int $document): View|StreamedResponse
    {
        $this->access->manage('clients.view');
        $record = $this->findAccessibleDocument($document);

        if ($request->query('download') === '1') {
            abort_unless(
                $record->storage_disk === self::DISK &&
                $record->storage_path &&
                Storage::disk(self::DISK)->exists($record->storage_path),
                404,
                'Document file not found.'
            );
            $extension = pathinfo($record->storage_path, PATHINFO_EXTENSION);
            $safeType = Str::slug($record->document_type) ?: 'document';
            $filename = $safeType . '-' . $record->id . ($extension ? '.' . $extension : '');
            return Storage::disk(self::DISK)->download($record->storage_path, $filename);
        }

        return view('clients.documents.show', [
            'record' => $record->load(['client', 'verifiedBy']),
        ]);
    }

    /** GET /clients/documents/{document}/edit */
    public function edit(Request $request, int $document): View
    {
        $this->access->manage('clients.update');
        $record = $this->findAccessibleDocument($document);
        return view('clients.documents.edit', [
            'record' => $record,
            'clients' => $this->selectableClients((int) $record->client_id),
        ]);
    }

    /** PUT/PATCH /clients/documents/{document} */
    public function update(Request $request, int $document): RedirectResponse
    {
        $this->access->manage('clients.update');
        $record = $this->findAccessibleDocument($document);
        $data = $this->validatedData($request, creating: false);
        if ($data['status'] === 'verified' && $record->status !== 'verified') {
            throw ValidationException::withMessages(['status'=>'Verification must be completed by the assigned KYC reviewer.']);
        }
        $upload = $request->file('document_file');
        $newNumber = trim((string) $request->input('document_number', ''));
        $numberChanged = $newNumber !== '';
        $clientChanged = (int) $data['client_id'] !== (int) $record->client_id;
        if ($clientChanged) throw ValidationException::withMessages(['client_id'=>'An existing identity document cannot be reassigned to another client.']);
        $fileChanged = $upload !== null;
        $substantiveChange = $numberChanged || $clientChanged || $fileChanged ||
            $data['document_type'] !== $record->document_type ||
            (string)($data['issued_at'] ?? '') !== (string)($record->issued_at?->format('Y-m-d') ?? '') ||
            (string)($data['expires_at'] ?? '') !== (string)($record->expires_at?->format('Y-m-d') ?? '');

        if ($numberChanged) {
            $data['document_number_encrypted'] = Crypt::encryptString($newNumber);
        }

        // A new file, changed identity number, document type, or client invalidates prior verification.
        if ($substantiveChange) {
            $data['status'] = 'pending';
            $data['verified_by'] = null;
            $data['verified_at'] = null;
        } elseif ($data['status'] === 'verified') {
            if ($record->status !== 'verified') {
                $data['verified_by'] = auth()->id();
                $data['verified_at'] = now();
            }
        } else {
            $data['verified_by'] = null;
            $data['verified_at'] = null;
        }

        $oldStatus = $record->status;
        $oldDisk = $record->storage_disk;
        $oldPath = $record->storage_path;
        $newPath = null;

        try {
            DB::transaction(function () use ($record, $data, $upload, &$newPath, $substantiveChange, $oldStatus) {
                if ($upload !== null) {
                    $newPath = $this->storeFile($upload, $record);
                    $data['storage_disk'] = self::DISK;
                    $data['storage_path'] = $newPath;
                    $data['mime_type'] = $upload->getMimeType();
                    $data['file_size'] = $upload->getSize();
                }
                $record->update($data);
                // Invalidate KYC in the same database transaction as the document change.
                if ($substantiveChange || $oldStatus !== $data['status']) {
                    $client = DB::table('client_profiles')->where('tenant_id',$this->access->id())
                        ->where('id',$record->client_id)->lockForUpdate()->first();
                    if ($client && in_array($client->kyc_status,['approved','verified'],true)) {
                        DB::table('client_profiles')->where('tenant_id',$this->access->id())
                            ->where('id',$record->client_id)->update([
                                'kyc_status'=>'pending','kyc_assigned_to'=>null,
                                'kyc_decided_by'=>null,'kyc_decided_at'=>null,'updated_at'=>now(),
                            ]);
                        DB::table('client_kyc_events')->insert([
                            'tenant_id'=>$this->access->id(),'client_id'=>$record->client_id,
                            'actor_id'=>auth()->id(),'action'=>'document_changed',
                            'from_status'=>$client->kyc_status,'to_status'=>'pending',
                            'kyc_version'=>$client->kyc_version,
                            'notes'=>'Client document changed; KYC requires reassessment.',
                            'created_at'=>now(),'updated_at'=>now(),
                        ]);
                    }
                }
            });
        } catch (Throwable $e) {
            if ($newPath !== null) Storage::disk(self::DISK)->delete($newPath);
            throw $e;
        }

        if ($newPath !== null && $oldPath && $oldDisk === self::DISK && $oldPath !== $newPath) {
            Storage::disk(self::DISK)->delete($oldPath);
        }

        return redirect()->route('clients.documents.show', $record->id)
            ->with('success', $substantiveChange
                ? 'Document updated. Verification status was reset to pending.'
                : 'Client document updated successfully.');
    }

    /** No destroy method: your supplied resource does not register a delete route. */

    private function validatedData(Request $request, bool $creating): array
    {
        $tenantId = $this->access->id();
        $data = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('client_profiles', 'id')->where('tenant_id', $tenantId)],
            'document_type' => ['required', 'string', 'max:255'],
            'document_number' => ['nullable', 'string', 'max:255'],
            'document_file' => [$creating ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'issued_at' => ['nullable', 'date', 'before_or_equal:today'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:issued_at'],
            'status' => ['required', Rule::in($creating ? ['pending'] : self::STATUSES)],
        ]);

        if (!$this->accessibleClients()->whereKey((int) $data['client_id'])->exists()) {
            throw ValidationException::withMessages([
                'client_id' => 'The selected client is not accessible in your assigned branches.',
            ]);
        }

        unset($data['document_number'], $data['document_file']);
        return $data;
    }

    private function storeFile(UploadedFile $upload, ClientDocument $record): string
    {
        $extension = strtolower($upload->extension() ?: 'bin');
        $path = $upload->storeAs(
            'client-documents/' . $this->access->id() . '/' . $record->id,
            Str::random(40) . '.' . $extension,
            self::DISK
        );
        if (!$path) throw new \RuntimeException('Unable to save the client document.');
        return $path;
    }

    private function accessibleDocuments(): Builder
    {
        $query = ClientDocument::query()->where('tenant_id', $this->access->id());
        if (!$this->hasAllBranchAccess()) {
            $branchIds = $this->accessibleBranchIds();
            $query->whereHas('client', fn (Builder $q) => $q
                ->where('tenant_id', $this->access->id())
                ->whereIn('branch_id', $branchIds));
        }
        return $query;
    }

    private function findAccessibleDocument(int $id): ClientDocument
    {
        return $this->accessibleDocuments()->findOrFail($id);
    }

    private function accessibleClients(): Builder
    {
        $query = ClientProfile::query()->where('tenant_id', $this->access->id());
        if (!$this->hasAllBranchAccess()) {
            $query->whereIn('branch_id', $this->accessibleBranchIds());
        }
        return $query;
    }

    private function selectableClients(?int $selectedId = null)
    {
        $clients = $this->accessibleClients()->orderBy('client_number')->limit(1000)
            ->get(['id', 'client_number', 'first_name', 'middle_name', 'last_name', 'business_name']);

        if ($selectedId && !$clients->contains('id', $selectedId)) {
            $selected = $this->accessibleClients()->find($selectedId);
            if ($selected) $clients->push($selected);
        }
        return $clients;
    }

    private function hasAllBranchAccess(): bool
    {
        $tenantId = $this->access->id();
        $userId = auth()->id();
        $membership = DB::table('tenant_users')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->first(['is_owner']);

        abort_unless($membership, 403, 'Active institution membership is required.');
        if ((bool) $membership->is_owner) return true;

        return DB::table('sys_user_roles as ur')
            ->join('sys_roles as r', function ($join) {
                $join->on('r.id', '=', 'ur.role_id')
                    ->on('r.tenant_id', '=', 'ur.tenant_id');
            })
            ->where('ur.tenant_id', $tenantId)
            ->where('ur.user_id', $userId)
            ->where('r.name', 'tenant_admin')
            ->exists();
    }

    private function accessibleBranchIds(): array
    {
        return DB::table('branch_user_assignments as bua')
            ->join('branch_offices as b', function ($join) {
                $join->on('b.id', '=', 'bua.branch_id')
                    ->on('b.tenant_id', '=', 'bua.tenant_id');
            })
            ->where('bua.tenant_id', $this->access->id())
            ->where('bua.user_id', auth()->id())
            ->whereNull('bua.ended_at')
            ->distinct()
            ->pluck('bua.branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
