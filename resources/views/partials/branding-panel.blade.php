{{-- Decision D-39 (Phase 9D): the theme panel offers only the institution's branding, saved for everyone in it. --}}
@php
    $brandingValues = \App\Services\Tenants\InstitutionBranding::for($brandingTenantId);
    // Evaluated for the panel's institution directly: pages outside the institution middleware (Help, My Profile) have no tenant context.
    $brandingCanEdit = $brandingTenantId && auth()->check()
        && app(\App\Services\Access\PermissionResolver::class)->allows((int) $brandingTenantId, (int) auth()->id(), (string) config('tenant_management.permissions.settings.update'));
    $brandingLabels = [
        'font' => ['sans-serif' => 'Sans-serif', 'serif' => 'Serif', 'monospace' => 'Monospace'],
        'base' => ['slate' => 'Slate', 'gray' => 'Gray', 'zinc' => 'Zinc', 'neutral' => 'Neutral', 'stone' => 'Stone'],
        'radius' => ['0' => 'Square', '0.5' => 'Small', '1' => 'Default', '1.5' => 'Large', '2' => 'Round'],
    ];
@endphp
<form class="offcanvas offcanvas-end" tabindex="-1" id="offcanvas-settings" role="dialog" aria-modal="true" aria-labelledby="offcanvas-settings-title"
      method="POST" action="{{ $brandingCanEdit ? route('tenant.settings.branding.update') : '#' }}" data-msp-branding>
    @csrf @method('PUT')
    <div class="offcanvas-header">
        <h2 class="offcanvas-title" id="offcanvas-settings-title">Institution branding</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        @if(!$brandingTenantId)
            <p class="text-secondary">Platform pages use the standard look. Each institution chooses its own colours from this panel inside the institution.</p>
        @else
            <p class="text-secondary">
                @if($brandingCanEdit)
                    These colours and fonts apply to <strong>everyone</strong> in the institution. Choose and preview them here, then save.
                @else
                    Your institution's colours and font are set by its administrator. Light or dark mode is your own choice: use the moon/sun button in the top bar.
                @endif
            </p>
            <fieldset class="mb-4" @disabled(!$brandingCanEdit)>
                <legend class="form-label">Accent colour</legend>
                <div class="row g-2">
                    @foreach(\App\Services\Tenants\InstitutionBranding::OPTIONS['primary'] as $colour)
                        <div class="col-auto">
                            <label class="form-colorinput" title="{{ ucfirst($colour) }}">
                                <input type="radio" name="primary" value="{{ $colour }}" class="form-colorinput-input" data-brand-attr="theme-primary" aria-label="{{ ucfirst($colour) }}" @checked($brandingValues['primary'] === $colour)>
                                <span class="form-colorinput-color bg-{{ $colour }}"></span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            @foreach(['font' => ['Font', 'theme-font'], 'base' => ['Grey tone', 'theme-base'], 'radius' => ['Corner radius', 'theme-radius']] as $key => [$label, $attr])
                <fieldset class="mb-4" @disabled(!$brandingCanEdit)>
                    <legend class="form-label">{{ $label }}</legend>
                    <div class="form-selectgroup">
                        @foreach($brandingLabels[$key] as $value => $text)
                            <label class="form-selectgroup-item">
                                <input type="radio" name="{{ $key }}" value="{{ $value }}" class="form-selectgroup-input" data-brand-attr="{{ $attr }}" @checked($brandingValues[$key] === (string) $value)>
                                <span class="form-selectgroup-label">{{ $text }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        @endif
    </div>
    @if($brandingCanEdit)
        <div class="offcanvas-footer border-top p-3 d-flex gap-2">
            <button type="button" class="btn" data-msp-branding-defaults>Standard look</button>
            <button type="submit" class="btn btn-primary flex-fill">Save for the institution</button>
        </div>
    @endif
</form>
