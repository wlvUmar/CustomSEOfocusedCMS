<?php
/**
 * Meta (Facebook) Pixel. Renders nothing unless a numeric Pixel ID is set
 * in Admin → SEO settings (seo_settings.meta_pixel_id).
 *
 * Usage: $metaPixelPart = 'head' | 'noscript'; include this file.
 */
$metaPixelId = preg_replace('/\D/', '', (string)(($seo ?? [])['meta_pixel_id'] ?? ''));
if ($metaPixelId === '') {
    return;
}
$metaPixelPart = $metaPixelPart ?? 'head';
?>
<?php if ($metaPixelPart === 'head'): ?>
    <!-- Meta Pixel Code -->
    <script>
    !function(f,b,e,v,n,t,s)
    {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
    n.callMethod.apply(n,arguments):n.queue.push(arguments)};
    if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
    n.queue=[];t=b.createElement(e);t.async=!0;
    t.src=v;s=b.getElementsByTagName(e)[0];
    s.parentNode.insertBefore(t,s)}(window, document,'script',
    'https://connect.facebook.net/en_US/fbevents.js');
    fbq('init', '<?= $metaPixelId ?>');
    fbq('track', 'PageView');
    </script>
    <!-- End Meta Pixel Code -->
<?php else: ?>
    <!-- Meta Pixel Code (noscript) -->
    <noscript><img height="1" width="1" style="display:none"
    src="https://www.facebook.com/tr?id=<?= $metaPixelId ?>&amp;ev=PageView&amp;noscript=1"
    alt=""/></noscript>
    <!-- End Meta Pixel Code -->
<?php endif; ?>
