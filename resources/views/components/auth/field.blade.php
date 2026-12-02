@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'autocomplete' => null,
    'autofocus' => false,
    'required' => true,
    'hint' => null,
    // Spans both columns when the field is in a two-column grid.
    'wide' => false,
])

<div @class(['sign-in-field', 'is-wide' => $wide])>
    <label for="{{ $name }}">{{ $label }}@if ($required) <span class="text-danger" title="Required" aria-hidden="true">*</span>@else <span class="text-muted fw-normal">(optional)</span>@endif</label>
    @if ($type === 'password')
        <div class="password-wrap">
            <input id="{{ $name }}" name="{{ $name }}" type="password" maxlength="255"
                   class="form-control @error($name) is-invalid @enderror"
                   @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
                   @required($required) @if ($autofocus) autofocus @endif>
            <button type="button" class="password-toggle" data-toggle-password="{{ $name }}">Show</button>
        </div>
    @else
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" maxlength="255"
               value="{{ old($name, $value) }}"
               class="form-control @error($name) is-invalid @enderror"
               @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
               @required($required) @if ($autofocus) autofocus @endif>
    @endif
    @if ($hint)
        <div class="form-text">{{ $hint }}</div>
    @endif
    @error($name)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
