<?php
require_once __DIR__.'/includes/db.php';
require_once __DIR__.'/includes/brand.php';
header('Content-Type: application/xml; charset=utf-8');
echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
function lfLocation($path): void {
    echo '<url><loc>'.htmlspecialchars(lfBase($path),ENT_XML1|ENT_QUOTES,'UTF-8').'</loc></url>';
}
foreach (['','about.php','services.php','products.php','blog.php','contact.php','faq.php','api-docs.php','terms.php'] as $p) lfLocation($p);
foreach ([
    'blog_post.php?slug='=>'SELECT slug FROM seo_blogs WHERE status=1',
    'blog_view.php?slug='=>"SELECT slug FROM blogs WHERE status='published' AND NOT EXISTS(SELECT 1 FROM seo_blogs WHERE seo_blogs.slug=blogs.slug AND seo_blogs.status=1)",
    'product_details.php?id='=>'SELECT id FROM products WHERE is_active=1',
    'service.php?id='=>'SELECT s.id FROM smm_services s JOIN smm_providers p ON p.id=s.provider_id WHERE p.is_active=1 AND s.is_active=1 AND s.owner_disabled=0 AND s.manually_deleted=0'
] as $prefix=>$sql) {
    $cursor=$db->query($sql);
    while (($value=$cursor->fetchColumn())!==false) lfLocation($prefix.rawurlencode((string)$value));
}
echo '</urlset>';
