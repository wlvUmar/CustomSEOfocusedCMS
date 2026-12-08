<?php
/**
 * Migration: Meta (Facebook) Pixel ID in SEO settings.
 * Editable from Admin → SEO settings. Empty = pixel not rendered.
 * Safe to re-run (IF NOT EXISTS).
 */
return [
    "ALTER TABLE seo_settings ADD COLUMN IF NOT EXISTS meta_pixel_id VARCHAR(32) NOT NULL DEFAULT '' AFTER social_youtube",
];
