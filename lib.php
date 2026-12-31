<?php
require_once __DIR__ . '/email_templates.php';

/**
 * ALERTAS RR — motor (standalone)
 * DB próprio (SQLite), API Anthropic com busca na web, dedupe, log, e-mail.
 */

// ============ BANCO ============
function alDb() {
    static $pdo;
    if ($pdo) return $pdo;
    if (!is_dir(dirname(ALERTAS_DB))) mkdir(dirname(ALERTAS_DB), 0755, true);
    $pdo = new PDO('sqlite:' . ALERTAS_DB);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("PRAGMA journal_mode=WAL;");
    alInitDb($pdo);
    return $pdo;
}

function alInitDb($pdo) {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS cfg (
        chave TEXT PRIMARY KEY,
        valor TEXT
    );
    CREATE TABLE IF NOT EXISTS editais (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        hash TEXT UNIQUE NOT NULL,
        orgao TEXT NOT NULL,
        data_publicacao TEXT,
        tipo TEXT,
        numero TEXT,
        prazo_inscricao TEXT,
        requisitos TEXT,
        link TEXT,
        link_pdf TEXT,
        resumo TEXT,
        retificacao INTEGER DEFAULT 0,
        categoria TEXT DEFAULT 'confirmado',
        motivo_revisao TEXT,
        criado_em DATETIME DEFAULT CURRENT_TIMESTAMP
    );
    CREATE TABLE IF NOT EXISTS log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        executado_em DATETIME DEFAULT CURRENT_TIMESTAMP,
        status TEXT,
        encontrados INTEGER DEFAULT 0,
        revisao INTEGER DEFAULT 0,
        mensagem TEXT
    );
    ");
    $pdo->exec("INSERT OR IGNORE INTO cfg (chave,valor) VALUES
        ('provedor','gemini'),
        ('modelo_gemini','gemini-2.5-flash'),
        ('gemini_api_key',''),
        ('ativo','1'),
        ('modelo','claude-sonnet-4-6'),
        ('email_notif','1'),
        ('anthropic_api_key',''),
        ('lotes_categorias','apartamento'),
        ('lotes_termos','Monte Cristo')
    ");

    // Radar de lotes (08/10/2026) - ver lib_lotes.php
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS lotes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        hash TEXT UNIQUE NOT NULL,
        fonte TEXT NOT NULL,
        leilao TEXT, comitente TEXT, numero TEXT,
        titulo TEXT, descricao TEXT, categoria TEXT,
        municipio TEXT, bairro TEXT,
        valor_avaliacao REAL DEFAULT 0, valor_lance REAL DEFAULT 0, valor_rotulo TEXT,
        data_leilao TEXT, data_fim TEXT, situacao TEXT,
        link TEXT, foto TEXT, extra TEXT,
        oculto INTEGER DEFAULT 0,
        criado_em TEXT, visto_em TEXT
    );
    ");

    /*
     * Editais vencidos saem da tela (pedido de 08/10/2026), mas NAO saem do
     * banco: o PNCP olha 180 dias para tras e devolveria o mesmo edital no
     * dia seguinte - sem a linha, o hash some e o alerta repete. Por isso
     * prazo_fim (para saber que venceu) e oculto (o "arquivar" do painel).
     */
    $cols = [];
    foreach ($pdo->query("PRAGMA table_info(editais)") as $c) $cols[$c['name']] = true;
    if (!isset($cols['prazo_fim'])) $pdo->exec("ALTER TABLE editais ADD COLUMN prazo_fim TEXT");
    if (!isset($cols['oculto']))    $pdo->exec("ALTER TABLE editais ADD COLUMN oculto INTEGER DEFAULT 0");
    if (!isset($cols['prazo_fim'])) {
        $up = $pdo->prepare("UPDATE editais SET prazo_fim=? WHERE id=?");
        foreach ($pdo->query("SELECT id, prazo_inscricao FROM editais")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $up->execute([alPrazoFim($r['prazo_inscricao']), $r['id']]);
        }
    }

    /*
     * Mapa de ruas (09/10/2026): coordenada de cada imovel e o cache do
     * geocodificador (Nominatim pede para nao repetir pergunta). geo = precisao
     * ('endereco', 'bairro', 'municipio'); geo_chave = o endereco que gerou o
     * ponto - mudou o endereco (ou a regra), localiza de novo.
     */
    $cols = [];
    foreach ($pdo->query("PRAGMA table_info(lotes)") as $c) $cols[$c['name']] = true;
    if (!isset($cols['lat']))       $pdo->exec("ALTER TABLE lotes ADD COLUMN lat REAL");
    if (!isset($cols['lon']))       $pdo->exec("ALTER TABLE lotes ADD COLUMN lon REAL");
    if (!isset($cols['geo']))       $pdo->exec("ALTER TABLE lotes ADD COLUMN geo TEXT");
    if (!isset($cols['geo_chave'])) $pdo->exec("ALTER TABLE lotes ADD COLUMN geo_chave TEXT");
    $pdo->exec("CREATE TABLE IF NOT EXISTS geo (q TEXT PRIMARY KEY, lat REAL, lon REAL, tipo TEXT, em TEXT)");
}

/*
 * Ultimo dia de inscricao, 'AAAA-MM-DD', a partir do texto livre do prazo.
 * "Propostas ate 31/03/2026 14:00 (abertura 13/03/2026 08:00)" -> 2026-03-31
 * (a data que vem depois do "ate" manda; sem "ate", vale a mais tarde).
 * Sem data reconhecivel devolve '' - e edital sem data NUNCA e dado como vencido.
 */
function alPrazoFim($txt) {
    $t = alSleNorm((string)$txt);
    $datas = [];
    if (preg_match_all('~(\d{1,2})/(\d{1,2})/(\d{4})~', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) $datas[] = [$x[0][1], sprintf('%04d-%02d-%02d', $x[3][0], $x[2][0], $x[1][0])];
    }
    if (preg_match_all('~(\d{4})-(\d{2})-(\d{2})~', $t, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        foreach ($m as $x) $datas[] = [$x[0][1], "{$x[1][0]}-{$x[2][0]}-{$x[3][0]}"];
    }
    $datas = array_values(array_filter($datas, function ($d) { return checkdate((int)substr($d[1], 5, 2), (int)substr($d[1], 8, 2), (int)substr($d[1], 0, 4)); }));
    if (!$datas) return '';
    if (preg_match('~(?<![A-Z])ATE(?![A-Z])~', $t, $a, PREG_OFFSET_CAPTURE)) {
        usort($datas, function ($x, $y) { return $x[0] - $y[0]; });
        foreach ($datas as $d) if ($d[0] > $a[0][1]) return $d[1];
    }
    return max(array_column($datas, 1));
}

// Prazo ja passou? (o dia do prazo ainda conta como aberto)
function alItemVencido(array $item) {
    $p = trim((string)($item['prazo_fim'] ?? ''));
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $p)) $p = alPrazoFim($item['prazo_inscricao'] ?? '');
    return alEditalVencido(['prazo_fim' => $p]);
}

function alEditalVencido(array $e) {
    $p = substr((string)($e['prazo_fim'] ?? ''), 0, 10);
    return $p !== '' && $p < date('Y-m-d');
}

function alCfg($chave) {
    $s = alDb()->prepare("SELECT valor FROM cfg WHERE chave=?");
    $s->execute([$chave]);
    return $s->fetchColumn();
}

function alSetCfg($chave, $valor) {
    alDb()->prepare("INSERT OR REPLACE INTO cfg (chave,valor) VALUES (?,?)")->execute([$chave, $valor]);
}

// ============ AUTH (painel) ============
function alAdmin() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    return !empty($_SESSION['al_admin']);
}

function alLogin($senha) {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (hash_equals(ALERTAS_SENHA, (string)$senha)) {
        $_SESSION['al_admin'] = 1;
        return true;
    }
    return false;
}

function alLogout() {
    if (session_status() === PHP_SESSION_NONE) session_start();
    unset($_SESSION['al_admin']);
}

// ============ PROMPT DO AGENTE ============
function alMontarPrompt(array $links_conhecidos) {
    $hoje = date('d/m/Y');
    // Janela dinâmica: cobre todo o período desde o último scan (+2 dias de folga).
    // Primeiro scan ou scan semanal → 10 dias. Mínimo 3, máximo 30.
    $ultima = alCfg('ultima_verificacao');
    $dias = $ultima ? (int)ceil((time() - strtotime($ultima)) / 86400) + 2 : 10;
    $dias = max(3, min(30, $dias));
    $conhecidos_txt = $links_conhecidos
        ? "EDITAIS JÁ REGISTRADOS (NÃO reporte novamente nenhum destes):\n- " . implode("\n- ", $links_conhecidos)
        : "Nenhum edital registrado até o momento.";

    return <<<PROMPT
Você é um agente especializado em monitoramento de editais públicos. Hoje é {$hoje}.

MISSÃO: Verificar se foram publicados novos editais relacionados ao credenciamento, cadastramento, chamamento público ou habilitação de LEILOEIROS OFICIAIS no Estado de Roraima, Brasil. Foque em publicações dos últimos {$dias} dias, mas inclua também editais mais antigos cujo prazo de inscrição ainda esteja aberto.

FONTES PRIORITÁRIAS (pesquise nelas via busca na web):
- Folha BV (folhabv.com.br) — categoria Editais
- Diário Oficial do Estado de Roraima (DOE-RR / imprensaoficial.rr.gov.br)
- Governo do Estado de Roraima (portal.rr.gov.br)
- Secretaria de Licitações e Contratações do Estado (SELC-RR)
- Junta Comercial do Estado de Roraima (JUCERR)
- Tribunal de Justiça de Roraima (tjrr.jus.br)
- Ministério Público de Roraima (mprr.mp.br)
- Tribunal de Contas do Estado de Roraima (tcerr.tc.br)
- Assembleia Legislativa de Roraima (al.rr.leg.br)
- Diário Oficial dos Municípios do Estado de Roraima — AMR/SIGPub (diariomunicipal.com.br/amr) — FONTE PRIORITÁRIA: publica os atos oficiais de TODAS as prefeituras de RR
- Prefeitura de Boa Vista (boavista.rr.gov.br e publicacoes.boavista.rr.gov.br)
- Câmara Municipal de Boa Vista
- Portais das demais prefeituras municipais de Roraima: Alto Alegre, Amajari, Bonfim, Cantá, Caracaraí, Caroebe, Iracema, Mucajaí, Normandia, Pacaraima, Rorainópolis, São João da Baliza, São Luiz e Uiramutã (pesquise "prefeitura de [município] RR" + palavras-chave)
- Câmaras municipais dos demais municípios de RR
- Demais órgãos públicos estaduais e municipais de Roraima

PALAVRAS-CHAVE: leiloeiro, leiloeiros, leiloeiro oficial, credenciamento, cadastramento, chamamento público, habilitação, cadastro de leiloeiros, contratação de leiloeiro, leilão oficial, alienação de bens, hasta pública. Considere sinônimos e variações.

CRITÉRIOS:
- IGNORE editais que apenas mencionem leilões sem abrir novo credenciamento/cadastramento de leiloeiros.
- PRIORIZE publicações cujo objetivo seja credenciar, cadastrar, habilitar ou contratar leiloeiros oficiais.
- Verifique a data da publicação antes de incluir.
- NÃO reporte edital cujo prazo de inscrição já terminou antes de hoje.
- Em "prazo_fim" coloque o último dia para se inscrever no formato AAAA-MM-DD; deixe vazio se o credenciamento for permanente ou se a data não aparecer.
- Se o edital for atualização ou retificação, marque "retificacao": true.
- Se houver dúvida sobre a relevância, coloque em "revisao" explicando o motivo.

{$conhecidos_txt}

FORMATO DE RESPOSTA — responda SOMENTE com JSON válido, sem markdown, sem texto antes ou depois, exatamente nesta estrutura:
{
  "novidades": [
    {
      "orgao": "Nome do órgão responsável",
      "data_publicacao": "AAAA-MM-DD",
      "tipo": "Tipo do edital (ex.: Chamamento Público, Credenciamento)",
      "numero": "Número do edital ou vazio",
      "prazo_inscricao": "Prazo para inscrição ou vazio",
      "prazo_fim": "AAAA-MM-DD ou vazio",
      "requisitos": "Requisitos principais resumidos",
      "link": "URL da publicação",
      "link_pdf": "URL do PDF ou vazio",
      "resumo": "Resumo em até 10 linhas",
      "retificacao": false
    }
  ],
  "revisao": [
    {
      "orgao": "...", "data_publicacao": "...", "tipo": "...", "numero": "...",
      "prazo_inscricao": "...", "prazo_fim": "...", "requisitos": "...", "link": "...", "link_pdf": "...",
      "resumo": "...", "retificacao": false,
      "motivo": "Por que este resultado precisa de revisão manual"
    }
  ]
}
Nos campos, escreva só o que consta na publicação. Se um dado não foi encontrado, deixe o campo vazio: nunca escreva "não especificado", "não identificado" nem comentários sobre a busca, os snippets ou a necessidade de verificação manual (isso vai apenas no campo "motivo" da revisão). Em "link", use a URL final da fonte, nunca um endereço de redirecionamento da busca.
Se não houver nenhuma novidade, responda: {"novidades": [], "revisao": []}
PROMPT;
}

// ============ CHAMADA À API ANTHROPIC (busca na web) ============
/*
 * Escolhe o provedor do scan. Config 'provedor': 'gemini' (padrao) ou 'claude'.
 * Os dois recebem o MESMO prompt e devolvem o MESMO array - quem chama nao
 * precisa saber qual rodou.
 */
function alChamarModelo($prompt) {
    return (alCfg('provedor') === 'claude')
        ? alChamarClaude($prompt)
        : alChamarGemini($prompt);
}

/*
 * O Gemini cita as fontes por um redirecionador do Vertex
 * (vertexaisearch.cloud.google.com/grounding-api-redirect/...). Esse endereco
 * nao serve para nos: e ilegivel, expira, e o hash de deduplicacao usa o link -
 * link instavel faria o mesmo edital alertar de novo a cada scan. Entao
 * seguimos o redirecionamento e guardamos a URL real.
 */
function alResolverLink($url) {
    $url = trim((string)$url);
    if ($url === '' || strpos($url, 'grounding-api-redirect') === false) return $url;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_NOBODY         => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'AlertasRR/1.0',
    ]);
    curl_exec($ch);
    $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    // Se nao resolveu, devolve o original - melhor um link feio que nenhum.
    return ($final !== '' && strpos($final, 'grounding-api-redirect') === false) ? $final : $url;
}

function alChamarGemini($prompt) {
    $key = trim((string)alCfg('gemini_api_key'));
    if ($key === '') {
        throw new Exception('Chave da API Gemini nao configurada (painel admin).');
    }
    $modelo = alCfg('modelo_gemini') ?: 'gemini-2.5-flash';

    /*
     * google_search = grounding: o modelo pesquisa de verdade antes de responder.
     * Sem isso ele responderia de cabeca, que e o pior cenario possivel aqui.
     * Nota: com grounding ligado o Gemini nao aceita responseMimeType=json, por
     * isso o formato e cobrado no proprio prompt e o JSON e extraido do texto.
     */
    $payload = json_encode([
        'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
        'tools'    => [['google_search' => new stdClass()]],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/'
         . rawurlencode($modelo) . ':generateContent';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 240,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $key,   // no header, nunca na URL (nao vaza em log)
        ],
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) throw new Exception("cURL: {$err}");
    $data = json_decode($resp, true);
    if ($code !== 200) {
        $msg = $data['error']['message'] ?? substr($resp, 0, 300);
        throw new Exception("Gemini HTTP {$code}: {$msg}");
    }

    $texto = '';
    foreach (($data['candidates'][0]['content']['parts'] ?? []) as $p) {
        $texto .= (string)($p['text'] ?? '');
    }
    if (trim($texto) === '') throw new Exception('Gemini devolveu resposta sem texto.');

    $texto = preg_replace('/```(json)?/i', '', $texto);
    $ini = strpos($texto, '{');
    $fim = strrpos($texto, '}');
    if ($ini === false || $fim === false || $fim <= $ini) {
        throw new Exception('JSON nao encontrado na resposta: ' . substr(trim($texto), 0, 200));
    }
    $json = json_decode(substr($texto, $ini, $fim - $ini + 1), true);
    if (!is_array($json)) throw new Exception('JSON invalido na resposta do Gemini.');

    // Troca os links de redirecionamento pelas URLs reais.
    foreach (['novidades', 'revisao'] as $lista) {
        foreach (($json[$lista] ?? []) as $k => $item) {
            if (!empty($item['link']))     $json[$lista][$k]['link']     = alResolverLink($item['link']);
            if (!empty($item['link_pdf'])) $json[$lista][$k]['link_pdf'] = alResolverLink($item['link_pdf']);
        }
    }
    return $json;
}

function alChamarClaude($prompt) {
    $key = trim((string)alCfg('anthropic_api_key'));
    if ($key === '') {
        throw new Exception('Chave da API Anthropic não configurada (painel admin).');
    }
    $modelo = alCfg('modelo') ?: 'claude-sonnet-4-6';

    $payload = json_encode([
        'model'      => $modelo,
        'max_tokens' => 4096,
        'messages'   => [['role' => 'user', 'content' => $prompt]],
        'tools'      => [[
            'type'     => 'web_search_20250305',
            'name'     => 'web_search',
            'max_uses' => 15,
        ]],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 240,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
        ],
    ]);
    $resp = curl_exec($ch);
    $err  = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) throw new Exception("cURL: {$err}");
    $data = json_decode($resp, true);
    if ($code !== 200) {
        $msg = $data['error']['message'] ?? substr($resp, 0, 300);
        throw new Exception("API HTTP {$code}: {$msg}");
    }

    $texto = '';
    foreach (($data['content'] ?? []) as $bloco) {
        if (($bloco['type'] ?? '') === 'text') $texto .= $bloco['text'];
    }
    if ($texto === '') throw new Exception('Resposta sem texto.');

    $texto = preg_replace('/```(json)?/i', '', $texto);
    $ini = strpos($texto, '{');
    $fim = strrpos($texto, '}');
    if ($ini === false || $fim === false || $fim <= $ini) {
        throw new Exception('JSON não encontrado na resposta: ' . substr(trim($texto), 0, 200));
    }
    $json = json_decode(substr($texto, $ini, $fim - $ini + 1), true);
    if (!is_array($json)) throw new Exception('JSON inválido na resposta.');
    return $json;
}

// ============ PERSISTÊNCIA ============
function alHash($item) {
    $norm = function($v) {
        $v = preg_replace('/\s+/', ' ', trim((string)$v));
        return function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
    };
    return sha1($norm($item['orgao'] ?? '') . '|' . $norm($item['numero'] ?? '') . '|' . $norm($item['link'] ?? ''));
}

// ---------------------------------------------------------------
// LEILOES DA RECEITA FEDERAL (SLE) - fonte DETERMINISTICA, sem IA
// ---------------------------------------------------------------
/*
 * Por que esta fonte NAO entra no prompt do Claude:
 * o portal https://www25.receita.fazenda.gov.br/sle-sociedade/portal e uma
 * aplicacao JavaScript - o HTML dele traz literalmente so "Carregando...".
 * Nem a busca web nem o modelo enxergam a lista de leiloes ali. Colocar essa
 * URL entre as fontes do prompt nao traria resultado nenhum e ainda daria ao
 * modelo a chance de inventar. O que existe e a API JSON publica que a propria
 * pagina consome, e e ela que consultamos aqui: sem chave, sem IA, sem
 * alucinacao possivel - ou o leilao esta no feed, ou nao esta.
 */
define('AL_SLE_API',    'https://www25.receita.fazenda.gov.br/sle-sociedade/api/editais-disponiveis');
define('AL_SLE_PORTAL', 'https://www25.receita.fazenda.gov.br/sle-sociedade/portal/edital/');

/*
 * Termos que marcam Roraima no feed. Conferido em 06/08/2026 na lista de
 * unidadesExecutoras da propria API (89 unidades): existe UMA "BOA VISTA", e
 * ela e a de RR. Pacaraima e Bonfim entram por serem as aduanas de fronteira
 * do estado. Se um dia a Receita abrir unidade "Boa Vista" em outro estado,
 * este e o ponto a apertar (dai olhar tambem o uaNm por extenso).
 */
function alSleTermosRR() {
    return ['RORAIMA', 'BOA VISTA', 'PACARAIMA', 'BONFIM'];
}

function alSleNorm($s) {
    $map = ['Á'=>'A','À'=>'A','Ã'=>'A','Â'=>'A','É'=>'E','Ê'=>'E','Í'=>'I','Ó'=>'O',
            'Ô'=>'O','Õ'=>'O','Ú'=>'U','Ç'=>'C','á'=>'a','à'=>'a','ã'=>'a','â'=>'a',
            'é'=>'e','ê'=>'e','í'=>'i','ó'=>'o','ô'=>'o','õ'=>'o','ú'=>'u','ç'=>'c'];
    $s = strtr((string)$s, $map);
    return function_exists('mb_strtoupper') ? mb_strtoupper($s, 'UTF-8') : strtoupper($s);
}

// "2026-08-25 12:00" -> "25/08 12:00"
function alSleData($s) {
    $t = strtotime((string)$s);
    return $t ? date('d/m H:i', $t) : trim((string)$s);
}

/*
 * Le o feed do SLE e devolve SO os leiloes de Roraima, no formato que o
 * alSalvarItem() ja espera. Lanca Exception se o feed nao responder - quem
 * chama registra no log e segue.
 */
function alSleLeiloesRR() {
    $ch = curl_init(AL_SLE_API);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_USERAGENT      => 'AlertasRR/1.0 (+' . ALERTAS_URL . ')',
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false || $code < 200 || $code >= 300) {
        throw new Exception("SLE/Receita respondeu http={$code}");
    }
    $j = json_decode($resp, true);
    if (!is_array($j) || !isset($j['situacoes'])) {
        throw new Exception('SLE/Receita devolveu JSON fora do formato esperado');
    }
    return array_merge(alSleFiltrarRR($j), alSleRegionaisRR($j));
}

/*
 * Edital regional (Belem/2a RF etc.) com lote guardado em RR (09/11/2026 - o
 * 200100/2/2026 tinha 71 lotes em Boa Vista e Pacaraima e nao avisou). So os
 * abertos (2/3): fechado nao serve e ler 300 lotes de cada encerrado sairia
 * caro. O detalhe dos lotes vem do cache do radar (alSleDetalhe, lib_lotes.php),
 * que o cron enche antes desta etapa. orgao/numero/link iguais aos do filtro
 * por cidade: o hash do edital nao muda e o aviso nao repete.
 */
function alSleRegionaisRR(array $j) {
    $itens = []; $limite = microtime(true) + (php_sapi_name() === 'cli' ? 150 : 20);
    foreach ($j['situacoes'] as $bloco) foreach (($bloco['lista'] ?? []) as $e) {
        if (!in_array((int)($e['codigoSituacao'] ?? 0), [2, 3], true)) continue;
        if (alSleEditalRR($e) || !alSleEditalRegional($e)) continue;
        $por = alSleRegionalRR($e, $limite);
        if (!$por) continue; // null = leitura incompleta (proxima rodada); [] = nenhum em RR
        $tot = array_sum($por);
        $onde = [];
        foreach ($por as $rc => $q) $onde[] = $rc . ' (' . $q . ')';

        $prazo = 'Propostas: ' . alSleData($e['dataInicioPropostas'] ?? '')
               . ' a ' . alSleData($e['dataFimPropostas'] ?? '')
               . ' | Lances: ' . alSleData($e['dataAberturaLances'] ?? '');
        $itens[] = [
            'orgao'           => 'Receita Federal - ' . trim((string)($e['uaNm'] ?? 'unidade nao informada')),
            'data_publicacao' => substr((string)($e['dataInicioPropostas'] ?? ''), 0, 10),
            'tipo'            => 'Leilao eletronico da Receita (SLE)',
            'numero'          => (string)($e['edital'] ?? ''),
            'prazo_inscricao' => $prazo,
            'prazo_fim'       => substr((string)($e['dataFimPropostas'] ?? ''), 0, 10),
            'requisitos'      => !empty($e['permitePF']) ? 'Aceita pessoa fisica.' : 'Somente pessoa juridica.',
            'link'            => AL_SLE_PORTAL . trim((string)($e['edle'] ?? '')),
            'link_pdf'        => '',
            'resumo'          => 'Edital REGIONAL da Receita (' . trim((string)($e['cidade'] ?? '?')) . ') com '
                                 . $tot . ' de ' . (int)($e['lotes'] ?? 0) . ' lotes guardados em Roraima: '
                                 . implode(', ', $onde) . '. ' . $prazo . '.',
            'retificacao'     => 0,
        ];
    }
    return $itens;
}

// Separada da leitura de proposito: da para testar o filtro e o formato do
// item com um JSON salvo, sem depender da rede.
function alSleFiltrarRR(array $j) {
    $termos = alSleTermosRR();
    $itens  = [];

    foreach ($j['situacoes'] as $bloco) {
        foreach (($bloco['lista'] ?? []) as $e) {
            $alvo = alSleNorm(($e['cidade'] ?? '') . ' ' . ($e['uaNm'] ?? ''));
            $bate = false;
            foreach ($termos as $t) { if (strpos($alvo, $t) !== false) { $bate = true; break; } }
            if (!$bate) continue;

            $prazo = 'Propostas: ' . alSleData($e['dataInicioPropostas'] ?? '')
                   . ' a ' . alSleData($e['dataFimPropostas'] ?? '')
                   . ' | Lances: ' . alSleData($e['dataAberturaLances'] ?? '');

            $itens[] = [
                'orgao'           => 'Receita Federal - ' . trim((string)($e['uaNm'] ?? 'unidade nao informada')),
                'data_publicacao' => substr((string)($e['dataInicioPropostas'] ?? ''), 0, 10),
                'tipo'            => 'Leilao eletronico da Receita (SLE)',
                'numero'          => (string)($e['edital'] ?? ''),
                'prazo_inscricao' => $prazo,
                'prazo_fim'       => substr((string)($e['dataFimPropostas'] ?? ''), 0, 10),
                'requisitos'      => !empty($e['permitePF'])
                                     ? 'Aceita pessoa fisica.' : 'Somente pessoa juridica.',
                'link'            => AL_SLE_PORTAL . trim((string)($e['edle'] ?? '')),
                'link_pdf'        => '',
                'resumo'          => 'Leilao da Receita Federal em ' . trim((string)($e['cidade'] ?? '?'))
                                     . '. Unidade: ' . trim((string)($e['uaNm'] ?? '?'))
                                     . '. Lotes: ' . (int)($e['lotes'] ?? 0)
                                     . '. ' . $prazo . '.',
                'retificacao'     => 0,
            ];
        }
    }
    return $itens;
}

// ---------------------------------------------------------------
// PNCP - PORTAL NACIONAL DE CONTRATACOES PUBLICAS (deterministico)
// ---------------------------------------------------------------
/*
 * Desde a Lei 14.133/2021 todo orgao publico e obrigado a publicar suas
 * contratacoes no PNCP. E a fonte com maior cobertura para credenciamento de
 * leiloeiro em municipio pequeno - justamente o que a busca na web nao acha.
 *
 * Caso que motivou: credenciamento de leiloeiros do Municipio de Caracarai/RR,
 * publicado em 22/06/2026 com prazo ate 17/08/2026. O agente por busca web nao
 * encontrou em nenhum scan; a API do PNCP devolve numa chamada.
 *
 * A consulta EXIGE codigoModalidadeContratacao (sem ele o PNCP responde 400),
 * entao varremos as modalidades onde um leiloeiro pode aparecer. Sao poucas
 * requisicoes por dia, todas GET num JSON publico.
 */
define('AL_PNCP_API',    'https://pncp.gov.br/api/consulta/v1/contratacoes/publicacao');
define('AL_PNCP_EDITAL', 'https://pncp.gov.br/app/editais/');

// Quantos dias para tras varrer. Amplo de proposito: edital de credenciamento
// costuma ficar meses com inscricao aberta (o de Caracarai passou de 50 dias
// entre publicacao e prazo). Repeticao nao gera alerta duplicado - o hash de
// deduplicacao usa orgao|numero|link, e o numero do PNCP e unico.
define('AL_PNCP_DIAS', 180);

/*
 * Segundos que a varredura do PNCP pode consumir no total, e ele depende de
 * QUEM chamou:
 *   - cron (CLI): 90s. Nao ha proxy no caminho, o limite e so o do PHP (300s).
 *   - painel (web): 25s. A Hostinger corta a requisicao em ~60s (504) e mata o
 *     processo junto - com 47s de PNCP + o modelo, o botao EXECUTAR_SCAN_AGORA
 *     nunca chegava ao fim. Medido em 06/08/2026.
 * O que fica de fora no modo web sao as modalidades menos provaveis (a lista
 * esta em ordem de importancia) e o cron da noite cobre.
 */
define('AL_PNCP_ORCAMENTO', php_sapi_name() === 'cli' ? 90 : 25);

function alPncpModalidades() {
    return [
        12 => 'Credenciamento',
        9  => 'Inexigibilidade',
        8  => 'Dispensa',
        6  => 'Pregao eletronico',
        4  => 'Concorrencia eletronica',
        1  => 'Leilao eletronico',
        13 => 'Leilao presencial',
    ];
}

// So interessa o que fala de leiloeiro/leilao no objeto.
function alPncpInteressa($objeto) {
    $o = alSleNorm($objeto);
    foreach (['LEILOEIR', 'LEILAO', 'HASTA PUBLICA', 'ALIENACAO DE BENS'] as $t) {
        if (strpos($o, $t) !== false) return true;
    }
    return false;
}

function alPncpGet($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'AlertasRR/1.0 (+' . ALERTAS_URL . ')',
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($resp === false || $code < 200 || $code >= 300) return null; // 204 = sem resultado
    return json_decode($resp, true);
}

/*
 * Varre o PNCP em busca de contratacoes de RR que citem leiloeiro/leilao.
 * Devolve no formato que alSalvarItem() espera.
 */
function alPncpLeiloeirosRR() {
    $de  = date('Ymd', time() - AL_PNCP_DIAS * 86400);
    $ate = date('Ymd', time() + 86400); // +1 dia de folga no fuso do PNCP
    $itens = [];
    $erros = 0;
    $inicio = microtime(true);

    /*
     * A API do PNCP oscila MUITO: a mesma consulta responde em 3s e, minutos
     * depois, estoura 25s (medido em 06/08/2026). Por isso ela tem orcamento
     * de tempo proprio - o scan do Claude nao pode ficar refem dela. As
     * modalidades estao em ordem de importancia: se o tempo acabar, o que
     * fica de fora e o menos provavel, e o scan de amanha tenta de novo
     * (a janela de 180 dias garante que nada se perde por atraso de um dia).
     */
    foreach (alPncpModalidades() as $cod => $nome) {
        if ((microtime(true) - $inicio) > AL_PNCP_ORCAMENTO) break;
        $url = AL_PNCP_API . '?dataInicial=' . $de . '&dataFinal=' . $ate
             . '&codigoModalidadeContratacao=' . $cod . '&uf=RR&pagina=1&tamanhoPagina=50';
        $j = alPncpGet($url);
        if ($j === null) { $erros++; continue; }

        foreach (($j['data'] ?? []) as $d) {
            $objeto = (string)($d['objetoCompra'] ?? '');
            if (!alPncpInteressa($objeto)) continue;

            $uni  = $d['unidadeOrgao'] ?? [];
            $org  = $d['orgaoEntidade'] ?? [];
            $cnpj = preg_replace('/\D+/', '', (string)($org['cnpj'] ?? ''));
            $ano  = (int)($d['anoCompra'] ?? 0);
            $seq  = (int)($d['sequencialCompra'] ?? 0);

            $abre  = !empty($d['dataAberturaProposta'])    ? date('d/m/Y H:i', strtotime($d['dataAberturaProposta'])) : '';
            $fecha = !empty($d['dataEncerramentoProposta']) ? date('d/m/Y H:i', strtotime($d['dataEncerramentoProposta'])) : '';
            $prazo = $fecha ? ('Propostas ate ' . $fecha . ($abre ? ' (abertura ' . $abre . ')' : '')) : '';

            $itens[] = [
                'orgao'           => trim((string)($org['razaoSocial'] ?? '?'))
                                     . ' - ' . trim((string)($uni['municipioNome'] ?? '?')) . '/RR'
                                     . (!empty($uni['nomeUnidade']) ? ' (' . trim($uni['nomeUnidade']) . ')' : ''),
                'data_publicacao' => substr((string)($d['dataPublicacaoPncp'] ?? ''), 0, 10),
                'tipo'            => 'PNCP - ' . trim((string)($d['modalidadeNome'] ?? $nome))
                                     . (!empty($d['tipoInstrumentoConvocatorioNome'])
                                        ? ' / ' . trim($d['tipoInstrumentoConvocatorioNome']) : ''),
                'numero'          => (string)($d['numeroControlePNCP'] ?? ''),
                'prazo_inscricao' => $prazo,
                'prazo_fim'       => !empty($d['dataEncerramentoProposta']) ? date('Y-m-d', strtotime($d['dataEncerramentoProposta'])) : '',
                'requisitos'      => trim((string)(($d['amparoLegal']['nome'] ?? '')
                                     . ' ' . ($d['amparoLegal']['descricao'] ?? ''))),
                'link'            => ($cnpj && $ano && $seq) ? AL_PNCP_EDITAL . $cnpj . '/' . $ano . '/' . $seq : '',
                'link_pdf'        => trim((string)($d['linkSistemaOrigem'] ?? '')),
                'resumo'          => preg_replace('/\s+/', ' ', $objeto),
                'retificacao'     => 0,
            ];
        }
    }

    if ($erros === count(alPncpModalidades())) {
        throw new Exception('PNCP nao respondeu em nenhuma modalidade');
    }
    return $itens;
}

/*
 * $fonte_oficial = item do PNCP/SLE. Nesses o prazo vem de campo estruturado,
 * entao um edital ja conhecido tem o prazo atualizado (prorrogacao reabre o
 * edital na tela). Item da busca com IA nunca sobrescreve nada.
 */

/**
 * Monitor Direto da Página Oficial de Editais de Credenciamento Abertos do TJRR
 * https://www.tjrr.jus.br/index.php/editais-de-credenciamento-abertos
 * Captura qualquer edital de credenciamento publicado pelo TJRR (leiloeiros, peritos, medicina, etc).
 */
function alTjrrCredenciamentosAbertos() {
    $url = 'https://www.tjrr.jus.br/index.php/editais-de-credenciamento-abertos';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $html = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if (!$html && $err) {
        throw new Exception("Falha ao acessar TJRR: " . $err);
    }
    if (!$html) return [];

    if (!preg_match_all('~<tr[^>]*>(.*?)</tr>~is', $html, $matches)) {
        return [];
    }

    $itens = [];
    foreach ($matches[1] as $rowHtml) {
        if (!preg_match_all('~<td[^>]*>(.*?)</td>~is', $rowHtml, $cellMatches)) {
            continue;
        }
        $cells = $cellMatches[1];
        if (count($cells) < 4) continue;

        $numero = trim(strip_tags($cells[0]));
        $objeto = trim(strip_tags($cells[1]));
        $pub    = trim(strip_tags($cells[2]));
        $sit    = trim(strip_tags($cells[3]));

        // Ignora cabeçalhos
        if (stripos($numero, 'Credenciamento') !== false || stripos($objeto, 'Objeto') !== false || $numero === '') {
            continue;
        }

        // Link de download do PDF / arquivo
        $linkPdf = '';
        if (isset($cells[4]) && preg_match('~href="([^"]+)"~i', $cells[4], $linkM)) {
            $linkPdf = trim($linkM[1]);
            if (strpos($linkPdf, 'http') !== 0) {
                $linkPdf = 'https://www.tjrr.jus.br' . '/' . ltrim($linkPdf, '/');
            }
        }

        // Formata data de publicação YYYY-MM-DD
        $dataPub = '';
        if (preg_match('~(\d{2})/(\d{2})/(\d{4})~', $pub, $dM)) {
            $dataPub = $dM[3] . '-' . $dM[2] . '-' . $dM[1];
        }

        $situacaoFormatada = (stripos($sit, 'Aberto') !== false) ? 'Aberto' : 'Encerrado';
        $prazoFim = ($situacaoFormatada === 'Aberto') ? '2099-12-31' : '2000-01-01';

        $itens[] = [
            'orgao'            => 'Tribunal de Justiça de Roraima (TJRR)',
            'data_publicacao'  => $dataPub,
            'tipo'             => 'Credenciamento TJRR',
            'numero'           => $numero,
            'prazo_inscricao'  => $situacaoFormatada === 'Aberto' ? 'Edital Aberto / Contínuo' : 'Encerrado',
            'requisitos'       => 'Credenciamento oficial publicado no portal do TJRR.',
            'link'             => $url,
            'link_pdf'         => $linkPdf,
            'resumo'           => preg_replace('/\s+/', ' ', $objeto),
            'retificacao'      => 0,
            'prazo_fim'        => $prazoFim,
        ];
    }

    return $itens;
}

/**
 * Busca direta no PNCP por editais de leiloeiro com status=recebendo_proposta em RR.
 * Captura credenciamentos abertos de longo prazo (mesmo publicados há mais de 180 dias).
 */
function alPncpBuscaAbertosRR() {
    $url = 'https://pncp.gov.br/api/search/?q=leiloeiro&tipos_documento=edital&ordenacao=-data&pagina=1&tam_pagina=50&status=recebendo_proposta&ufs=RR';
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if (!$raw && $err) {
        throw new Exception('Falha ao consultar busca PNCP: ' . $err);
    }
    $j = json_decode((string)$raw, true);
    if (!is_array($j) || !isset($j['items'])) {
        return [];
    }

    $itens = [];
    foreach ($j['items'] as $it) {
        $orgao = trim((string)($it['orgao_nome'] ?? ''));
        $unid  = trim((string)($it['unidade_nome'] ?? ''));
        $mun   = trim((string)($it['municipio_nome'] ?? ''));
        $uf    = trim((string)($it['uf'] ?? 'RR'));
        if ($unid !== '' && stripos($orgao, $unid) === false) {
            $orgao .= ' · ' . $unid;
        }
        if ($mun !== '') {
            $orgao .= ' — ' . $mun . '/' . $uf;
        }

        $dataPub = substr((string)($it['data_publicacao_pncp'] ?? ''), 0, 10);
        $prazoFim = substr((string)($it['data_fim_vigencia'] ?? ''), 0, 10);
        $prazoTxt = '';
        if (preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $prazoFim, $m)) {
            $prazoTxt = $m[3] . '/' . $m[2] . '/' . $m[1];
        }

        $itemUrl = trim((string)($it['item_url'] ?? ''));
        $link = $itemUrl !== '' ? ('https://pncp.gov.br/app' . $itemUrl) : 'https://pncp.gov.br/app/editais?q=leiloeiro&status=recebendo_proposta&pagina=1&ufs=RR';
        $mod = trim((string)($it['modalidade_licitacao_nome'] ?? 'Credenciamento'));
        $num = trim((string)($it['numero_controle_pncp'] ?? ($it['title'] ?? '')));
        $desc = trim(preg_replace('/\s+/', ' ', (string)($it['description'] ?? '')));

        $itens[] = [
            'orgao'           => $orgao !== '' ? $orgao : 'Órgão PNCP (RR)',
            'data_publicacao' => $dataPub,
            'tipo'            => 'PNCP - ' . $mod,
            'numero'          => $num,
            'prazo_inscricao' => $prazoTxt,
            'requisitos'      => trim((string)($it['amparo_legal_nome'] ?? 'Credenciamento aberto no PNCP (recebendo propostas).')),
            'link'            => $link,
            'link_pdf'        => '',
            'resumo'          => $desc,
            'retificacao'     => 0,
            'prazo_fim'       => $prazoFim,
        ];
    }
    return $itens;
}

function alSalvarItem($item, $categoria, $fonte_oficial = false) {
    $prazo_fim = trim((string)($item['prazo_fim'] ?? ''));
    if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $prazo_fim)) $prazo_fim = alPrazoFim($item['prazo_inscricao'] ?? '');
    $stmt = alDb()->prepare("INSERT OR IGNORE INTO editais
        (hash, orgao, data_publicacao, tipo, numero, prazo_inscricao, requisitos, link, link_pdf, resumo, retificacao, categoria, motivo_revisao, prazo_fim)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
    $stmt->execute([
        alHash($item),
        trim((string)($item['orgao'] ?? 'Órgão não identificado')),
        trim((string)($item['data_publicacao'] ?? '')),
        trim((string)($item['tipo'] ?? '')),
        trim((string)($item['numero'] ?? '')),
        trim((string)($item['prazo_inscricao'] ?? '')),
        trim((string)($item['requisitos'] ?? '')),
        trim((string)($item['link'] ?? '')),
        trim((string)($item['link_pdf'] ?? '')),
        trim((string)($item['resumo'] ?? '')),
        !empty($item['retificacao']) ? 1 : 0,
        $categoria,
        trim((string)($item['motivo'] ?? '')),
        $prazo_fim,
    ]);
    if ($stmt->rowCount() > 0) return true;
    if ($fonte_oficial && $prazo_fim !== '') {
        alDb()->prepare("UPDATE editais SET prazo_fim=?, prazo_inscricao=? WHERE hash=?")
            ->execute([$prazo_fim, trim((string)($item['prazo_inscricao'] ?? '')), alHash($item)]);
    }
    return false;
}

/*
 * Fontes oficiais de edital (Receita/SLE + PNCP): GET em JSON publico, sem
 * IA, sem custo. Roda em toda execucao do cron e no botao do painel; avisa por
 * e-mail na hora, sem esperar a busca com IA (licao de 06/08/2026: o aviso
 * nao pode morrer junto se o proxy cortar o modelo no meio).
 */
function alVerificarFontes() {
    $achados = []; $erros = [];
    foreach ([['Receita/SLE', 'alSleLeiloesRR'], ['PNCP', 'alPncpLeiloeirosRR'], ['PNCP Abertos', 'alPncpBuscaAbertosRR'], ['TJRR Credenciamento', 'alTjrrCredenciamentosAbertos']] as [$nome, $fn]) {
        try {
            foreach ($fn() as $item) {
                // vencido entra no banco (guarda o hash) mas nao vira alerta
                if (alSalvarItem($item, 'confirmado', true) && !alItemVencido($item)) $achados[] = $item;
            }
        } catch (Exception $ex) { $erros[] = $nome . ': ' . $ex->getMessage(); }
    }
    alDb()->prepare("INSERT INTO log (status, encontrados, mensagem) VALUES (?,?,?)")
        ->execute([$erros ? 'erro' : 'ok', count($achados),
                   'Fontes oficiais (sem IA)' . ($erros ? ' :: ' . implode(' | ', $erros) : '')]);
    if (!$erros) alSetCfg('fontes_ok', date('Y-m-d H:i:s'));
    if ($achados && alCfg('email_notif')) alNotificar($achados, count($achados), 0);
    return ['novos' => count($achados), 'erros' => $erros];
}

// ============ EXECUÇÃO PRINCIPAL ============
function alVerificar() {
    $pdo = alDb();
    if (!alCfg('ativo')) {
        return ['status' => 'inativo', 'novos' => 0, 'revisao' => 0];
    }
    @set_time_limit(300);

    /*
     * Receita/SLE e PNCP rodam ANTES do modelo e por fora dele: GET em JSON
     * publico, nao custam API e nao podem ser derrubados por falha do modelo.
     * E avisam JA - em 06/08/2026 o e-mail com 4 editais nao saiu porque o
     * envio estava no fim do processo e o proxy cortou em 60s (504). O que a
     * fonte oficial acha nao pode depender de o scan do modelo chegar ao fim.
     */
    $n_sle = alVerificarFontes()['novos'];
    $sle_itens = []; // ja avisados la dentro - nao entram no e-mail do fim

    $rows = $pdo->query("SELECT orgao, numero, link FROM editais
        WHERE criado_em >= datetime('now','localtime','-120 days')
        ORDER BY criado_em DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC);
    $conhecidos = [];
    foreach ($rows as $r) {
        $ref = trim($r['link']) !== '' ? $r['link'] : trim($r['orgao'] . ' ' . $r['numero']);
        if ($ref !== '') $conhecidos[] = $ref;
    }

    try {
        $json = alChamarModelo(alMontarPrompt($conhecidos));
    } catch (Exception $e) {
        $pdo->prepare("INSERT INTO log (status, mensagem) VALUES ('erro', ?)")->execute([$e->getMessage()]);
        // O aviso das fontes oficiais ja saiu la em cima, antes desta chamada.
        throw $e;
    }

    $novos = $n_sle; $rev = 0; $novos_itens = $sle_itens; // $sle_itens ja esvaziado se houve aviso
    foreach (($json['novidades'] ?? []) as $item) {
        if (!is_array($item)) continue;
        if (alSalvarItem($item, 'confirmado') && !alItemVencido($item)) { $novos++; $novos_itens[] = $item; }
    }
    foreach (($json['revisao'] ?? []) as $item) {
        if (!is_array($item)) continue;
        if (alSalvarItem($item, 'revisao') && !alItemVencido($item)) { $rev++; $novos_itens[] = $item; }
    }

    $pdo->prepare("INSERT INTO log (status, encontrados, revisao, mensagem) VALUES ('ok', ?, ?, ?)")
        ->execute([$novos, $rev, $novos ? 'Novos editais encontrados' : 'Nenhuma novidade']);
    alSetCfg('ultima_verificacao', date('Y-m-d H:i:s'));

    if (($novos + $rev) > 0 && alCfg('email_notif')) {
        alNotificar($novos_itens, $novos, $rev);
    }

    return ['status' => 'ok', 'novos' => $novos, 'revisao' => $rev];
}

function alNotificar($itens, $novos, $rev) {
    $tem_leilao = false;
    foreach ($itens as $i) { if (strpos((string)($i['tipo'] ?? ''), 'Leilao eletronico da Receita') === 0) { $tem_leilao = true; break; } }
    $titulo  = $tem_leilao ? ">> {$novos} NOVIDADE(S) EM RR [RECEITA FEDERAL]" : ">> {$novos} NOVO(S) EDITAL(IS) DE LEILOEIRO EM RR";
    $subject = "=?UTF-8?B?" . base64_encode($titulo . ($rev ? " [+{$rev} P/ REVISAO]" : "")) . "?=";

    $plainBody  = "RADAR RR :: MONITOR DE EDITAIS E LEILÕES\r\n" . str_repeat('=', 50) . "\r\n\r\n";
    $htmlCards = "";
    foreach ($itens as $i) {
        $plainBody .= "[+] " . ($i['orgao'] ?? '?');
        if (!empty($i['numero'])) $plainBody .= " -- Edital {$i['numero']}";
        if (!empty($i['tipo']))   $plainBody .= " ({$i['tipo']})";
        $plainBody .= "\r\n";
        if (!empty($i['prazo_inscricao'])) $plainBody .= "    prazo: {$i['prazo_inscricao']}\r\n";
        if (!empty($i['link']))            $plainBody .= "    link.: {$i['link']}\r\n\r\n";

        $htmlCards .= alFormataCardEditalHTML($i);
    }
    $plainBody .= str_repeat('-', 50) . "\r\ndetalhes: " . ALERTAS_URL . "\r\n";

    $htmlBody = alEmailCabecalhoHTML("CHAMAMENTOS E EDITAIS PÚBLICOS");
    $htmlBody .= $htmlCards;
    $htmlBody .= alEmailRodapeHTML();

    $boundary = "==_BOUNDARY_" . md5(uniqid((string)time(), true));
    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "From: Radar RR <" . ALERTAS_EMAIL_FROM . ">\r\n";
    $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";

    $message  = "--{$boundary}\r\n";
    $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $message .= $plainBody . "\r\n\r\n";

    $message .= "--{$boundary}\r\n";
    $message .= "Content-Type: text/html; charset=UTF-8\r\n";
    $message .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $message .= $htmlBody . "\r\n\r\n";
    $message .= "--{$boundary}--\r\n";

    @mail(ALERTAS_EMAIL_DESTINO, $subject, $message, $headers);
}

// Radar de lotes em Roraima (08/10/2026)
require_once __DIR__ . '/lib_lotes.php';
