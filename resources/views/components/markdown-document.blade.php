@props(['name'])

@php
    $html = preg_replace_callback(
        '~<a href="mailto:([^"]+)">[^<]*</a>~',
        fn (array $link): string => view('components.email', ['address' => $link[1], 'attributes' => new Illuminate\View\ComponentAttributeBag])->render(),
        Str::markdown(File::get(resource_path("markdown/{$name}.md"))),
    );
@endphp

<article {{ $attributes->class(['document']) }}>
    {!! $html !!}
</article>
