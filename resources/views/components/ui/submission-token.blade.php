@php
    $token = \App\Support\SubmissionToken::issue();
@endphp
<input type="hidden" name="{{ \App\Support\SubmissionToken::FIELD_NAME }}" value="{{ $token }}">
