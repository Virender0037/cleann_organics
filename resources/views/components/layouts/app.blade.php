@props([
    'metaTitle' => null,
    'metaDescription' => null,
    'canonicalUrl' => null,
    'ogImage' => null,
    'ogImageAlt' => null,
    'ogType' => 'website',
    'noindex' => false,
])
<x-layouts.header
    :meta-title="$metaTitle"
    :meta-description="$metaDescription"
    :canonical-url="$canonicalUrl"
    :og-image="$ogImage"
    :og-image-alt="$ogImageAlt"
    :og-type="$ogType"
    :noindex="$noindex" />
    <main id="main-content" tabindex="-1">
        {{ $slot }}
    </main>
<x-layouts.footer />
</body>
</html>
