@props([
    'icon' => null,
    'appearance' => 'Default',
    'message' => '',
    'id' => null,
    'extra_class' => null,
    'disabled' => false,
])
<div data-mode="SupptextAppearance-{{ $appearance }} typoBody-Small" >
    <div
        class="supporting-text {{ $extra_class }}"
        @if($id) id="{{ $id }}" @endif
        @if($disabled) aria-disabled="true" onclick="return false;" @endif
    >
        @if(!is_null($icon))
            <i class="supporting-text-icon {{ $icon }}"></i>
        @endif
        {{ $message }}
    </div>
</div>
