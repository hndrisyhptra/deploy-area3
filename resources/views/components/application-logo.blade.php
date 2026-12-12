@props(['alt' => config('app.name')])

<img src="{{ asset('images/impact-logo.png') }}" alt="{{ $alt }}"
     width="1200" height="182" {{ $attributes->class('block') }}>
