@props(['title' => 'Tarik berkas ke sini', 'hint' => 'Pilih PDF, JPG, atau PNG · maksimal 5 MB'])

<div {{ $attributes->merge(['class' => 'ui-dropzone']) }}>
    <span class="ui-dropzone__icon" aria-hidden="true">⌕</span>
    <strong>{{ $title }}</strong>
    <span>{{ $hint }}</span>
    {{ $slot }}
</div>
