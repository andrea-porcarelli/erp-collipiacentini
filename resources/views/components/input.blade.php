@props([
    'state' => 'default',
    'leading' => null,
    'leading_style' => 'solid',
    'trailing' => null,
    'trailing_style' => 'solid',
    'label' => null,
    'class' => null,
    'name' => '',
    'placeholder' => null,
    'value' => null,
    'type' => 'text',
    'size' => 'Medium',
    'appearance' => 'Resting',
    'required' => false,
    'disabled' => false,
    'message' => null,
    'icon' => null,
    'model' => null,
    'maxlength' => null,
    'extra' => null,
    'translate' => false
])
@php
    $default = null;
    if (isset($value)){
        $default = $value;
    }
    if (isset($model->{$name})){
        $default = $model->{$name};
    }
    $remaining = isset($maxlength) ? ($maxlength - mb_strlen($default ?? '')) : null;
@endphp
<div class="text-field" data-mode="textfieldSize-{{ $size }} textfieldAppearance-{{ $appearance }}">
    @isset($label)
        <label>{!! $label !!} @if($required)* @endif</label>
    @endisset
    <div class="text-field-container">
        @isset($leading)
            <i class="fa-{{ $leading_style }} {{ $leading }} icon"></i>
        @endisset
        <input
            {{ $attributes->whereStartsWith(['wire:', 'x-', '@', ':']) }}
            class="input-miticko {{ $class }}"
            name="{{ $name }}"
            id="{{ $name }}"
            type="{{ $type }}"
            @isset($placeholder)
                placeholder="{{ $placeholder }}"
            @endisset
            @isset($default)
                value="{{ $default }}"
            @endisset
            @if($required)
                required
            @endif
            @if($disabled)
                disabled
            @endif
            @if($maxlength)
                maxlength="{{ $maxlength }}"
                oninput="this.closest('.text-field').querySelector('.char-count').textContent = ({{ $maxlength }} - [...this.value].length) + ' / {{ $maxlength }} caratteri rimanenti'"
            @endif
        />
        @isset($trailing)
            <i class="fa-{{ $trailing_style }} {{ $trailing }} icon"></i>
        @elseif($type === 'password')
            <i class="fa-regular fa-eye icon password-toggle" style="cursor: pointer;" data-password-toggle title="Mostra/nascondi password"></i>
        @endisset
        @isset($extra)
            <i class="extra">{{ $extra }}</i>
        @endisset
    </div>
    @if($maxlength && !isset($message))
        <x-supporting-text extra_class="char-count" :message="$remaining . ' / ' . $maxlength . ' caratteri rimanenti'"/>
    @endif
    @if($message !== null && !isset($maxlength))
        <x-supporting-text :message="$message" :icon="$icon"/>
    @endif
    @if($message && $maxlength)
        <div class="d-flex">
            <x-supporting-text extra_class="char-count" :message="$remaining . ' / ' . $maxlength . ' caratteri rimanenti '"/>&nbsp;<x-supporting-text :message="$message" :icon="$icon"/>
        </div>
    @endif
</div>
@once
    <script>
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-password-toggle]');
            if (!btn) return;
            e.preventDefault();
            const input = btn.closest('.text-field-container')?.querySelector('input');
            if (!input) return;
            const wasPassword = input.type === 'password';
            input.type = wasPassword ? 'text' : 'password';
            btn.classList.toggle('fa-eye', !wasPassword);
            btn.classList.toggle('fa-eye-slash', wasPassword);
        });
    </script>
@endonce
