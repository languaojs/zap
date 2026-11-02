{{-- Part of the Zap PHP Framework. --}}
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ $_description ?? 'Zap PHP Framework' }}">
    <meta name="base-url" content="{{ base_url() }}">
    {!! service('\Zap\Core\Utils\Security')->get_instance()->set_meta_token() !!}
    <title>{{ $title ?? 'Zap Framework' }}</title>
@if (config('vite.enabled', false))
    {!! vite($vite ?? null) !!}
@endif
@foreach ($cssAssets as $asset)
    <link rel="stylesheet" href="{{ $asset['url'] }}" @foreach ($asset['attributes'] as $attribute => $value) @if ($value === true) {{ $attribute }} @elseif ($value !== false && $value !== null) {{ $attribute }}="{{ $value }}" @endif @endforeach>
@endforeach
@stack('styles')
</head>
<body class="{{ $bodyClass ?? '' }}">
    {!! service('Zap\Core\Utils\Flasher')->flash() !!}
    @if (isset($partials['header']))
        @include($partials['header'])
    @endif
    @yield('content')
    @foreach ($jsAssets as $asset)
        <script src="{{ $asset['url'] }}" type="{{ $asset['type'] }}"@foreach ($asset['attributes'] as $attribute => $value) @if ($value === true) {{ $attribute }}@elseif ($value !== false && $value !== null) {{ $attribute }}="{{ $value }}" @endif @endforeach></script>
    @endforeach
    @stack('scripts')
    @if (isset($partials['footer']))
        @include($partials['footer'])
    @endif
</body>
</html>