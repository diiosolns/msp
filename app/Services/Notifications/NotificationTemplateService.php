<?php
namespace App\Services\Notifications;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class NotificationTemplateService
{
    public function __construct(private readonly NotificationAccess $access) {}
    public function tenantId(): int { return $this->access->tenantId(); }
    public function view(): void { $this->access->view('notifications.templates.view'); }
    public function manage(bool $existing): void { $this->access->manage($existing ? 'notifications.templates.update' : 'notifications.templates.create'); }
    public function find(int $id): object
    { return DB::table('notif_templates')->where('tenant_id', $this->tenantId())->where('id', $id)->first() ?? abort(404); }
    public function list(Request $request): array
    {
        $filters = $request->validate(['q'=>'nullable|string|max:120','channel'=>'nullable|in:email,sms','enabled'=>'nullable|in:all,1,0','per_page'=>'nullable|in:10,25,50,100']);
        $q = DB::table('notif_templates')->where('tenant_id', $this->tenantId());
        if (!empty($filters['q'])) $q->where(fn($x) => $x->where('code','like','%'.$filters['q'].'%')->orWhere('subject','like','%'.$filters['q'].'%'));
        if (!empty($filters['channel'])) $q->where('channel',$filters['channel']);
        if (isset($filters['enabled']) && $filters['enabled'] !== 'all') $q->where('enabled',(int)$filters['enabled']);
        return ['templates'=>$q->orderBy('code')->paginate((int)($filters['per_page']??25))->withQueryString(), 'filters'=>$filters];
    }
    public function validate(Request $request, ?int $id = null): array
    {
        $data = $request->validate([
            'code'=>['required','string','max:100','regex:/^[a-zA-Z0-9_.-]+$/',Rule::unique('notif_templates','code')->where('tenant_id',$this->tenantId())->where('channel',$request->input('channel'))->where('locale',$request->input('locale'))->ignore($id)],
            'channel'=>'required|in:email,sms', 'locale'=>['required','string','max:20','regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/',\App\Support\FormOptions::rule(\App\Support\FormOptions::locales(), $id ? DB::table('notif_templates')->where('tenant_id',$this->tenantId())->where('id',$id)->value('locale') : null)],
            'subject'=>'nullable|string|max:255','body'=>'required|string|max:20000',
            'variables'=>'nullable|string|max:5000', 'enabled'=>'nullable|boolean',
        ]);
        if ($data['channel'] === 'email' && empty($data['subject'])) throw ValidationException::withMessages(['subject'=>'Email templates require a subject.']);
        $raw = trim((string)($data['variables'] ?? ''));
        try { $variables = $raw === '' ? [] : json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw ValidationException::withMessages(['variables'=>'Enter a valid JSON array of variable names.']); }
        if (!is_array($variables) || !array_is_list($variables)) throw ValidationException::withMessages(['variables'=>'Variables must be a JSON array.']);
        foreach ($variables as $name) if (!is_string($name) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) throw ValidationException::withMessages(['variables'=>'Variable names must contain letters, numbers or underscores.']);
        if (count($variables) !== count(array_unique($variables))) throw ValidationException::withMessages(['variables'=>'Variable names must be unique.']);
        preg_match_all('/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/', ($data['subject']??'').' '.$data['body'], $matches);
        foreach (array_unique($matches[1]) as $used) if (!in_array($used,$variables,true)) throw ValidationException::withMessages(['variables'=>"Declare the variable '{$used}' in the JSON array."]);
        return ['code'=>$data['code'],'channel'=>$data['channel'],'locale'=>$data['locale'],'subject'=>$data['channel']==='email'?$data['subject']:null,
            'body'=>$data['body'],'variables'=>json_encode($variables, JSON_THROW_ON_ERROR),'enabled'=>$request->boolean('enabled') ? 1 : 0];
    }
    public function save(array $data, ?int $id = null): int
    {
        $this->manage($id !== null); $this->access->assertTransactional(['notif_templates']);
        return DB::transaction(function () use ($data,$id) {
            $before = $id ? (array)$this->find($id) : [];
            if ($id) DB::table('notif_templates')->where('tenant_id',$this->tenantId())->where('id',$id)->update($data+['updated_at'=>now()]);
            else $id = (int)DB::table('notif_templates')->insertGetId(['tenant_id'=>$this->tenantId()]+$data+['created_at'=>now(),'updated_at'=>now()]);
            $this->access->audit($before?'communications.template.updated':'communications.template.created','notif_templates',$id,$before,(array)$this->find($id));
            return $id;
        });
    }
    public function options(?string $channel = null)
    {
        $q=DB::table('notif_templates')->where('tenant_id',$this->tenantId())->where('enabled',1);
        if ($channel) $q->where('channel',$channel);
        return $q->orderBy('code')->get(['id','code','channel','locale']);
    }
    public function render(object $template, array $values): array
    {
        $allowed = json_decode((string)$template->variables,true) ?: [];
        $missing = array_values(array_diff($allowed,array_keys($values)));
        if ($missing) throw ValidationException::withMessages(['variables'=>'Missing variables: '.implode(', ',$missing)]);
        $replace=[];
        foreach ($allowed as $key) {
            if (!is_scalar($values[$key]) || is_bool($values[$key])) throw ValidationException::withMessages(['variables'=>"Variable {$key} must be text or a number."]);
            $replace['{{'.$key.'}}']=(string)$values[$key];
        }
        $apply = static function (?string $text) use ($replace): ?string {
            if ($text === null) return null;
            return preg_replace_callback('/\{\{\s*([A-Za-z_][A-Za-z0-9_]*)\s*\}\}/', static fn($m)=>$replace['{{'.$m[1].'}}']??$m[0], $text);
        };
        return ['subject'=>$apply($template->subject),'body'=>$apply($template->body)];
    }
}
