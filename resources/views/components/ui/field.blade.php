@props(['label', 'required' => false])

<label {{ $attributes->merge(['class' => 'ui-field']) }}>
    {{ $label }} @if($required)<span aria-hidden="true">*</span>@endif
    {{ $slot }}
</label>
