{{--
    Start Session button for an approved room request: starts the session in
    the requested room without scanning its QR code.
--}}
<form method="POST" action="{{ route('faculty.temporary-requests.start', $temporaryRequestId) }}" class="inline-form">
    @csrf
    <button type="submit" class="btn btn-primary btn-small">Start Session</button>
</form>
