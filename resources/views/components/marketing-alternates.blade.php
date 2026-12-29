@use('App\Support\MarketingUrl')

{{-- The two languages of the page being shown. Both pages print the same three
     links, which is what makes search engines treat them as a pair. --}}
<link rel="alternate" hreflang="en" href="{{ MarketingUrl::current('en') }}">
<link rel="alternate" hreflang="nl" href="{{ MarketingUrl::current('nl') }}">
<link rel="alternate" hreflang="x-default" href="{{ MarketingUrl::current('en') }}">
