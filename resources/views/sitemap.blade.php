<?xml version="1.0" encoding="UTF-8"?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    @foreach ($staticUrls as $url)
        <url><loc>{{ $url }}</loc><lastmod>{{ now()->toDateString() }}</lastmod></url>
    @endforeach
    @foreach ($cars as $car)
        <url><loc>{{ route('vehicles.show', $car->slug) }}</loc><lastmod>{{ $car->updated_at->toDateString() }}</lastmod></url>
    @endforeach
</urlset>
