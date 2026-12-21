 @props([
    'appearance' => 'Primary',
    'label' => null,
    'href' => null,
    'leading' => null,
    'trailing' => null,
])
 <a data-mode="standlinkAppearance-{{ $appearance }}" href="{{ $href }}">
     @isset($leading)
         <i class="fa-regular {{ $leading }} icon"></i>
     @endisset
     {{ $label }}
     @isset($trailing)
         <i class="fa-regular {{ $trailing }} icon"></i>
     @endisset
 </a>
