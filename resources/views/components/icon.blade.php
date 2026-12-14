@props(['name', 'sm' => false])
<svg {{ $attributes->class(['i', 'sm' => $sm]) }} aria-hidden="true"><use href="#{{ $name }}"/></svg>
