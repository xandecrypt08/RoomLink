@extends('layouts.app')

@section('title', 'Reading your file')

@section('content')

<div class="page-header">
    <div>
        <span class="page-eyebrow">IMPORT</span>
        <h1>Reading your file</h1>
        <p>{{ $fileName }} is being read. Photos and scanned pages take about 10 seconds each; you can wait here.</p>
    </div>
</div>

<div class="content-card reading-card" data-reading data-status-url="{{ route('documents.reading.status', $reading) }}">

    <div class="reading-progress" role="status" aria-live="polite">
        <span class="reading-spinner" aria-hidden="true"></span>
        <strong data-reading-text>Getting started…</strong>
    </div>

    <div class="reading-bar" aria-hidden="true"><span data-reading-bar></span></div>

    <div class="alert alert-error" data-reading-error hidden></div>

    <a href="{{ $back }}" class="btn btn-secondary" data-reading-back hidden>← Back</a>

    {{-- Sent once the file is read, to carry on with the import. --}}
    <form method="POST" action="{{ $action }}" data-reading-continue>
        @csrf
        @foreach($fields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <noscript><button type="submit" class="btn btn-primary">Continue</button></noscript>
    </form>

</div>

@endsection

@push('scripts')
<script>
    (function () {
        var card = document.querySelector('[data-reading]');
        var text = card.querySelector('[data-reading-text]');
        var bar = card.querySelector('[data-reading-bar]');
        var waited = 0;

        function check() {
            fetch(card.dataset.statusUrl, { headers: { Accept: 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (state) {
                    if (state.status === 'done') {
                        text.textContent = 'Done. Opening the review…';
                        bar.style.width = '100%';
                        card.querySelector('[data-reading-continue]').submit();
                        return;
                    }

                    if (state.status === 'failed') {
                        text.textContent = 'The file could not be read.';
                        card.querySelector('[data-reading-error]').textContent = state.message;
                        card.querySelector('[data-reading-error]').hidden = false;
                        card.querySelector('[data-reading-back]').hidden = false;
                        return;
                    }

                    if (state.pages > 0) {
                        text.textContent = 'Reading page ' + state.page + ' of ' + state.pages + '…';
                        bar.style.width = Math.round((state.page - 1) / state.pages * 100) + '%';
                    } else if ((waited += 2) > 30) {
                        text.textContent = 'Still waiting to start. RoomLink\'s background worker may not be running.';
                        card.querySelector('[data-reading-back]').hidden = false;
                    } else {
                        text.textContent = 'Reading…';
                    }

                    setTimeout(check, 2000);
                })
                .catch(function () { setTimeout(check, 4000); });
        }

        check();
    })();
</script>
@endpush
