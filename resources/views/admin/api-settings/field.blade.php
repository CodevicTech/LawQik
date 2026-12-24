@php
    [$group, $field] = explode('.', $setting['key'], 2);
    $id = $section.'-'.str_replace('.', '-', $setting['key']);
    $name = "settings[$group][$field]";
    $path = 'settings.'.$setting['key'];
    $value = $setting['secret'] ? '' : old($path, $setting['display_value']);
    $value = is_scalar($value) ? (string) $value : '';
    $placeholder = $setting['configured'] ? 'Leave blank to keep the saved value' : '';
@endphp

<div class="{{ $setting['key'] === 'push.firebase_account' ? 'col-12' : 'col-md-6' }} mb-3">
    <label class="form-label" for="{{ $id }}">{{ $setting['label'] }}</label>

    @if (! empty($setting['options']))
        <select class="form-select" id="{{ $id }}" name="{{ $name }}" aria-describedby="{{ $id }}-help">
            @if ($value === null || $value === '')
                <option value="">Select an option</option>
            @elseif (! in_array($value, $setting['options'], true))
                <option value="{{ $value }}">{{ $value }} (saved)</option>
            @endif
            @foreach ($setting['options'] as $option)
                <option value="{{ $option }}" @selected($value === $option)>{{ match ($option) {
                    'smtp' => $setting['key'] === 'smtp.encryption' ? 'STARTTLS (SMTP)' : 'SMTP',
                    'smtps' => 'Implicit TLS (SMTPS)',
                    's3' => 'S3-compatible',
                    default => ucfirst($option),
                } }}</option>
            @endforeach
        </select>
    @elseif ($setting['key'] === 'push.firebase_account')
        <textarea class="form-control" rows="4" id="{{ $id }}" name="{{ $name }}"
                  aria-describedby="{{ $id }}-help" autocomplete="off" spellcheck="false"
                  placeholder="{{ $placeholder ?: 'Paste the Firebase service account JSON' }}"></textarea>
    @else
        <input class="form-control" id="{{ $id }}" name="{{ $name }}" aria-describedby="{{ $id }}-help"
               type="{{ $setting['secret'] ? 'password' : 'text' }}" value="{{ $value }}"
               @if ($setting['secret']) autocomplete="new-password" placeholder="{{ $placeholder }}" @endif>
    @endif

    @if (in_array($setting['key'], ['object_cloud.cloudinary_secret', 'object_cloud.cloudinary_key'], true) && preg_match('/^[*•●\s]+$/u', (string) config($setting['config'])))
        <div class="form-text text-danger">Replace the saved masking characters with the actual credential.</div>
    @elseif ($setting['secret'] && $setting['configured'])
        <div class="form-text">Current value: ••••••••</div>
    @endif
    <div class="form-text" id="{{ $id }}-help">{{ $setting['description'] }}</div>
    @error($path)
        <div class="text-danger small" role="alert">{{ $message }}</div>
    @enderror
</div>
