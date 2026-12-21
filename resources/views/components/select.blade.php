@props([
    'state' => 'default',
    'leading' => null,
    'leading_style' => 'solid',
    'trailing' => null,
    'trailing_style' => 'solid',
    'label' => null,
    'class' => '',
    'supporting_text' => '',
    'name' => '',
    'placeholder' => null,
    'value' => null,
    'options' => [],
    'type' => 'text',
    'size' => 'Medium',
    'required' => false,
    'message' => null,
    'icon' => null,
    'model' => null,
])
@php
$default = null;
if (isset($value)){
    $default = $value;
}
if (isset($model->{$name})){
    $default = $model->{$name};
}
$hasOptionIcons = collect($options)->contains(fn ($o) => !empty($o['icon'] ?? null));
if ($hasOptionIcons) {
    $selectedIcon = collect($options)->first(fn ($o) => isset($default) && $default == ($o['id'] ?? null))['icon'] ?? null;
    $leading = $selectedIcon ?? $leading;
}
@endphp
<div class="text-field" data-mode="textfieldSize-{{ $size }}">
    @isset($label)
        <label>{!! $label !!}</label>
    @endisset
    <div class="text-field-container">
        @isset($leading)
            <i class="fa-{{ $leading_style }} {{ $leading }} icon"></i>
        @endisset
        <select
            {{ $attributes->whereStartsWith(['wire:', 'x-', '@', ':', 'data-']) }}
            @if($hasOptionIcons) data-icon-swap @endif
            class="input-miticko {{ $class }}"
            name="{{ $name }}"
            id="{{ $name }}"
        >
            <option value="">Scegli</option>
            @foreach($options as $option)
                <option
                    @if(isset($default) && $default == $option['id']) selected @endif
                    @if(!empty($option['icon'] ?? null)) data-icon="{{ $option['icon'] }}" @endif
                    value="{{ $option['id'] }}">{{ $option['label'] }}</option>
            @endforeach
        </select>
        @isset($trailing)
            <i class="fa-{{ $trailing_style }} {{ $trailing }} icon"></i>
        @endisset
    </div>
    @isset($message)
        <x-supporting-text :message="$message" :icon="$icon"/>
    @endisset
</div>
