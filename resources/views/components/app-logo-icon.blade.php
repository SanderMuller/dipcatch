{{-- Intrinsic size stated so the browser reserves the box before the file
     arrives. The mark sits in the header of every page, so without it every
     page shifts on load. The class on the usage decides the rendered size,
     at most 36px, so the file is 112px: sharp on a 3x screen. --}}
<img src="{{ asset('images/dipcatch-logo-small.webp') }}" alt="{{ config('app.name') }}" width="112" height="112" {{ $attributes }} />
