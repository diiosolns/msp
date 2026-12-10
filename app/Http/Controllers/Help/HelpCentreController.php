<?php

declare(strict_types=1);

namespace App\Http\Controllers\Help;

use App\Http\Controllers\Controller;
use App\Services\Help\HelpCentreService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Mail\Message;
use Illuminate\Validation\Rule;
use Throwable;

final class HelpCentreController extends Controller
{
    public function __construct(private readonly HelpCentreService $help) {}

    private function common(Request $request): array
    {
        abort_unless($request->user(), 401);
        return [
            'layout' => $this->help->layout($request->user()),
            'topics' => $this->help->topics(),
        ];
    }

    public function index(Request $request): View
    {
        return view('help.index', $this->common($request));
    }

    public function docs(Request $request): View
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:120']]);
        return view('help.docs.index', $this->common($request) + [
            'results' => $this->help->search($data['q'] ?? ''),
            'query' => $data['q'] ?? '',
        ]);
    }

    public function article(Request $request, string $slug): View
    {
        $article = $this->help->findTopic($slug);
        abort_unless($article !== null, 404);
        return view('help.docs.show', $this->common($request) + ['article' => $article]);
    }

    public function support(Request $request): View
    {
        $details = $this->help->supportDetails();
        $user = $request->user();
        $message = 'Hello ' . $details['name'] . ', I need assistance with my microfinance workspace. '
            . 'My account email is ' . (string) ($user?->email ?? '') . '.';
        return view('help.support', $this->common($request) + [
            'support' => $details,
            'whatsappUrl' => $details['whatsapp'] ? $this->help->whatsappLink($details['whatsapp'], $message) : null,
        ]);
    }

    public function sendSupport(Request $request): RedirectResponse
    {
        abort_unless($request->user(), 401);
        $data = $request->validateWithBag('support', [
            'category' => ['required', Rule::in(['account', 'access', 'loans', 'savings', 'payments', 'reports', 'billing', 'technical', 'other'])],
            'subject' => ['required', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:15', 'max:5000'],
        ]);

        $details = $this->help->supportDetails();
        if (!$details['email']) {
            return back()->withInput()->withErrors([
                'support' => 'Email support is not configured. Please use WhatsApp or contact your administrator.',
            ], 'support');
        }

        $user = $request->user();
        $tenantId = null;
        if (app()->bound(\App\Support\TenantContext::class)) {
            $tenantId = app(\App\Support\TenantContext::class)->id();
        }
        $subject = preg_replace('/[\r\n]+/', ' ', trim($data['subject']));
        $body = "Support request\n\n"
            . 'Category: ' . $data['category'] . "\n"
            . 'User: ' . (string) ($user->name ?? '') . "\n"
            . 'Email: ' . (string) ($user->email ?? '') . "\n"
            . 'User ID: ' . (string) $user->getAuthIdentifier() . "\n"
            . 'Institution ID: ' . ($tenantId ?? 'Not in tenant context') . "\n"
            . 'Subject: ' . $subject . "\n\n"
            . "Message:\n" . $data['message'] . "\n";

        try {
            Mail::raw($body, static function (Message $mail) use ($details, $user, $subject): void {
                $mail->to($details['email'])->subject('[MSP Support] ' . $subject);
                if (filter_var($user->email ?? null, FILTER_VALIDATE_EMAIL)) {
                    $mail->replyTo((string) $user->email, (string) ($user->name ?? 'User'));
                }
            });
        } catch (Throwable $e) {
            // Do not log the support message itself; it may contain confidential data.
            Log::error('Support email delivery failed', [
                'user_id' => $user->getAuthIdentifier(),
                'error_class' => get_class($e),
            ]);
            return back()->withInput()->withErrors([
                'support' => 'Your message could not be sent. Please try again or use WhatsApp.',
            ], 'support');
        }

        return redirect()->route('help.support')->with('success', 'Your support email has been submitted.');
    }
}
