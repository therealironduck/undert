@props(['address'])

{{-- Keeps the address out of reach for bots that search the page source. People can still read, copy and click it. --}}
@php([$name, $domain] = explode('@', $address, 2))
<a href="#" data-contact="{{ base64_encode($address) }}" onclick="this.href = 'mail' + 'to:' + atob(this.dataset.contact)" {{ $attributes }}>{{ $name }}&#64;<span hidden>no-spam.invalid </span>{{ $domain }}</a>
