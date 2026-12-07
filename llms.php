<?php
require_once __DIR__ . '/config.php';

header('Content-Type: text/plain; charset=UTF-8');

$pdo = alDb();
$lotes = [];
foreach ($pdo->query("SELECT * FROM lotes WHERE oculto=0")->fetchAll(PDO::FETCH_ASSOC) as $l) {
    if (!alLoteVisivel($l)) continue;
    $lotes[] = $l;
}
$abertos = [];
foreach ($pdo->query("SELECT * FROM editais ORDER BY criado_em DESC")->fetchAll(PDO::FETCH_ASSOC) as $ed) {
    if (!empty($ed['oculto']) || alEditalVencido($ed)) continue;
    if ($ed['categoria'] === 'revisao') continue;
    $abertos[] = $ed;
}

$edicao = (int)$pdo->query("SELECT COUNT(*) FROM log")->fetchColumn();
$meses = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$hoje_curto = (int)date('j') . ' ' . $meses[(int)date('n')] . ' ' . date('Y');

$por_mun = [];
foreach ($lotes as $l) {
    $m = trim((string)($l['municipio'] ?? ''));
    if ($m === '') $m = 'Boa Vista';
    $por_mun[$m] = ($por_mun[$m] ?? 0) + 1;
}
arsort($por_mun);
$muns_txt = [];
foreach ($por_mun as $m => $q) {
    $muns_txt[] = $m . ' (' . $q . ')';
}

echo "# Radar RR — Monitor de Leilões em Roraima\n\n";
echo "> Lotes de leilão em Roraima (imóveis e veículos do TJRR, TRF1, Caixa, bancos e leiloeiros locais) e editais de credenciamento de leiloeiros oficiais em RR. Edição nova todo dia.\n\n";
echo "## Edição do dia\n";
echo "- Edição: nº {$edicao} · {$hoje_curto}\n";
echo "- Total de lotes ativos em Roraima: " . count($lotes) . "\n";
echo "- Total de editais de credenciamento abertos: " . count($abertos) . "\n";
if ($muns_txt) {
    echo "- Municípios com lotes nesta edição: " . implode(', ', $muns_txt) . "\n";
} else {
    echo "- Municípios com lotes nesta edição: nenhum lote ativo no momento\n";
}
echo "\n## Sobre\n";
echo "- Monitor diário: imóveis (apartamentos, casas, terrenos, prédios e galpões) e veículos em leilão nos 15 municípios de Roraima (Boa Vista, Caracaraí, Caroebe, Amajari, Alto Alegre, Bonfim, Cantá, Iracema, Mucajaí, Normandia, Pacaraima, Rorainópolis, São João da Baliza, São Luiz do Anauá, Uiramutã)\n";
echo "- Fontes: TJRR, TRF1, Caixa, bancos, Receita Federal (SLE), PublicJud, PNCP e leiloeiros locais (Amazonas Leilões, WR Leilões, Spy Leilões, Garimpia, entre outros)\n";
echo "- Editais de credenciamento de leiloeiro oficial em RR\n";
echo "- Alertas por município, bairro, condomínio ou rua\n";
echo "- Site irmão: https://maycosantos.lel.br (leilões do Leiloeiro Público Oficial Mayco Santos, JUCERR 006/17)\n\n";
echo "## Páginas\n";
echo "- Home e lotes: https://radar.maycosantos.lel.br/\n";
echo "- Termos de Uso: https://radar.maycosantos.lel.br/termos\n";
