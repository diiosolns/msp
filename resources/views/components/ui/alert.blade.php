@props(['variant'=>'info'])<div {{ $attributes->class(['alert','alert-'.$variant]) }} role="alert">{{ $slot }}</div>
