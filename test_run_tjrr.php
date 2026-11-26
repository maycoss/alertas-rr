<?php
require_once dirname(__DIR__) . '/radar/config.php';
require_once dirname(__DIR__) . '/radar/lib.php';

$itens = alTjrrCredenciamentosAbertos();
echo "Total lidos da pagina do TJRR: " . count($itens) . "\n";
$novos = 0;
foreach ($itens as $it) {
    if ($it['situacao'] === 'Aberto') {
        $ok = alSalvarItem($it, 'confirmado', true);
        if ($ok) {
            echo "[NOVO] Cadastrado: {$it['numero']} - {$it['resumo']}\n";
            $novos++;
        } else {
            echo "[JA EXISTE] {$it['numero']}\n";
        }
    }
}
echo "Novos inseridos: $novos\n";
