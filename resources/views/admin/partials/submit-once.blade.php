{{-- Inside a create form whose controller saves through App\Support\SubmitOnce: the same form sent twice saves once. --}}
<input type="hidden" name="_submission" value="{{ Str::uuid() }}">
@error('_submission')<p class="field-error mb-4" role="alert">{{ $message }}</p>@enderror
