<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/xml; charset=UTF-8');
$hoje = date('Y-m-d');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
  <url>
    <loc>https://radar.maycosantos.lel.br/</loc>
    <lastmod><?= $hoje ?></lastmod>
    <changefreq>daily</changefreq>
    <priority>1.0</priority>
  </url>
  <url>
    <loc>https://radar.maycosantos.lel.br/termos</loc>
    <lastmod><?= $hoje ?></lastmod>
    <changefreq>monthly</changefreq>
    <priority>0.3</priority>
  </url>
</urlset>
