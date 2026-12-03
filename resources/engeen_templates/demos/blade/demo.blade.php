{{-- Blade: {{ }} escapes; {!! !!} prints trusted HTML. Name: 'demos.blade.demo' --}}
<div class="card-body">
    <h5 class="card-title">{{ $title }}</h5>
    <ul class="mb-2">
        @foreach ($items as $item)
            <li>{{ $loop->iteration }}. {{ $item }}</li>
        @endforeach
    </ul>
    <p class="mb-1">Escaped input: <code>{{ $userInput }}</code></p>
    @if ($showTip)<p class="text-muted small mb-0">Tip: {{ $tip }}</p>@endif
</div>
