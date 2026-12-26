<?php
/*
 * ALERTAS RR — Termos de Uso (09/10/2026, pedido do dono: "proibe passar a terceiros").
 * Texto estatico; o titular e o mesmo do site de leiloes (termos.php da raiz).
 */
require_once __DIR__ . '/config.php';
header_remove('Pragma');
header_remove('Expires');
header('Cache-Control: public, max-age=3600');
$atualizado = '26/12/2026';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Termos de Uso · Radar RR</title>
<meta name="description" content="Termos de uso do Radar RR: consulta pessoal, proibido copiar ou repassar o conteúdo a terceiros.">
<meta name="robots" content="index,follow">
<link rel="canonical" href="https://radar.maycosantos.lel.br/termos">
<meta name="theme-color" content="#030304">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Cdefs%3E%3ClinearGradient id='g' x2='1'%3E%3Cstop stop-color='%23EA580C'/%3E%3Cstop offset='1' stop-color='%23F7931A'/%3E%3C/linearGradient%3E%3C/defs%3E%3Crect width='64' height='64' rx='16' fill='%23030304'/%3E%3Cpath d='m30 12 14 14-6 6-14-14zM37 29 20 46M14 54h24' stroke='url(%23g)' stroke-width='5' fill='none' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Inter:wght@400;500;600&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
<style>
/* mesmos tokens do index.php ("Bitcoin DeFi") */
:root{
  --vazio:#030304; --materia:#0F1115; --luz:#FFFFFF; --poeira:#94A3B8;
  --fio:rgba(255,255,255,.10); --fio-2:rgba(255,255,255,.20); --texto-2:rgba(255,255,255,.78);
  --laranja:#F7931A; --brasa:#EA580C; --ouro:#FFD600;
  --grad:linear-gradient(to right,#EA580C,#F7931A); --grad-ouro:linear-gradient(to right,#F7931A,#FFD600);
  --brilho:0 0 20px -5px rgba(234,88,12,.5);
  --r-lg:8px; --r-xl:12px; --r-2xl:16px;
  --f-titulo:'Space Grotesk',system-ui,sans-serif;
  --f-corpo:'Inter',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
  --f-mono:'JetBrains Mono',ui-monospace,SFMono-Regular,Consolas,monospace;
  --margem:clamp(16px,4vw,40px);
  color-scheme:dark;
}
*,*::before,*::after{box-sizing:border-box}
*{margin:0;padding:0}
html{background:var(--vazio);-webkit-text-size-adjust:100%;scrollbar-color:var(--laranja) var(--materia)}
body{background:var(--vazio);color:var(--luz);font:400 16px/1.7 var(--f-corpo);min-height:100vh;-webkit-font-smoothing:antialiased}
::selection{background:rgba(247,147,26,.35);color:#fff}
a{color:var(--laranja);text-underline-offset:3px}
:focus-visible{outline:2px solid var(--laranja);outline-offset:3px}
.grad-texto{background:var(--grad-ouro);-webkit-background-clip:text;background-clip:text;color:transparent}

.topo{position:sticky;top:0;z-index:50;background:rgba(3,3,4,.72);-webkit-backdrop-filter:blur(14px);backdrop-filter:blur(14px);border-bottom:1px solid var(--fio)}
.topo-in{max-width:1280px;margin:0 auto;padding:0 var(--margem);display:flex;align-items:center;justify-content:space-between;gap:18px;height:64px}
.marca{display:inline-flex;align-items:center;gap:10px;text-decoration:none;color:#fff;font:700 17px/1 var(--f-titulo);letter-spacing:-.01em}
.marca-no{display:grid;place-items:center;width:34px;height:34px;border-radius:var(--r-lg);background:rgba(234,88,12,.2);border:1px solid rgba(234,88,12,.5);color:var(--laranja)}
.marca-no svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:4.5;stroke-linecap:round;stroke-linejoin:round}
.voltar{font:500 12px/1 var(--f-mono);letter-spacing:.14em;text-transform:uppercase;color:var(--poeira);text-decoration:none;padding:10px 12px;border-radius:999px}
.voltar:hover{color:var(--laranja);background:rgba(255,255,255,.06)}

.doc{max-width:820px;margin:0 auto;padding:clamp(48px,8vw,88px) var(--margem) 72px}
.kicker{font:500 12px/1 var(--f-mono);letter-spacing:.2em;text-transform:uppercase;color:var(--laranja)}
h1{font:700 clamp(38px,6vw,64px)/1.02 var(--f-titulo);letter-spacing:-.03em;margin-top:16px}
.lead{margin-top:20px;color:var(--poeira);font-size:17px;text-align:justify;hyphens:auto;-webkit-hyphens:auto}
.url{word-break:break-all} /* endereco nao hifeniza: sem isso o justificado abre buraco no celular */
.destaque{margin-top:32px;padding:20px 22px;border-radius:var(--r-xl);border:1px solid rgba(247,147,26,.45);background:rgba(247,147,26,.06);box-shadow:var(--brilho);
  font-size:15.5px;color:var(--texto-2);text-align:justify;hyphens:auto;-webkit-hyphens:auto}
.destaque b{color:#fff}
h2{display:flex;align-items:baseline;gap:14px;font:600 clamp(21px,2.6vw,26px)/1.25 var(--f-titulo);letter-spacing:-.015em;margin:48px 0 14px}
h2 span{font:500 13px/1 var(--f-mono);color:var(--laranja);letter-spacing:.06em}
p,li{color:var(--texto-2);text-align:justify;hyphens:auto;-webkit-hyphens:auto}
p+p{margin-top:12px}
ol,ul{margin:12px 0 0 22px;display:grid;gap:8px}
li::marker{color:var(--laranja);font-family:var(--f-mono);font-size:13px}
strong{color:#fff;font-weight:600}
.assina{margin-top:56px;padding-top:24px;border-top:1px solid var(--fio);font:400 13px/1.7 var(--f-mono);color:var(--poeira)}
.assina b{color:#fff;font-weight:500}
</style>
</head>
<body>

<header class="topo">
  <div class="topo-in">
    <a class="marca" href="<?= htmlspecialchars(ALERTAS_URL) ?>/"><span class="marca-no"><svg viewBox="0 0 64 64" aria-hidden="true"><path d="m30 10 14 14-6 6-14-14z"/><path d="m37 27-17 17"/><path d="M14 54h24"/><path d="m24 14-6 6M48 28l-6 6"/></svg></span><span>Alertas <span class="grad-texto">RR</span></span></a>
    <a class="voltar" href="<?= htmlspecialchars(ALERTAS_URL) ?>/">← Voltar ao radar</a>
  </div>
</header>

<main class="doc">
  <p class="kicker">// Documento</p>
  <h1>Termos de Uso</h1>
  <p class="lead">Estes Termos regem o acesso e o uso da página ALERTAS RR (<span class="url"><?= htmlspecialchars(preg_replace('~^https?://~', '', ALERTAS_URL)) ?></span>), mantida por <strong>Mayco Silva dos Santos</strong>, Leiloeiro Público Oficial, matrícula JUCERR 006/17 (“titular”). Ao acessar ou usar a página, o usuário declara que leu e aceita estes Termos. Quem não concordar deve deixar de usá-la.</p>

  <p class="destaque"><b>Em resumo:</b> a consulta é gratuita, pessoal e intransferível. <b>É proibido copiar, republicar, vender ou repassar a terceiros</b> as listas, os alertas, o mapa ou qualquer parte do conteúdo organizado aqui, por qualquer meio, sem autorização por escrito do titular. As informações vêm de fontes públicas e podem estar desatualizadas: o que vale é sempre o edital e o site oficial do leiloeiro.</p>

  <h2><span>01</span>O que é o ALERTAS RR</h2>
  <p>Serviço informativo que reúne, em um só lugar, lotes de leilão de bens situados em Roraima e editais de credenciamento de leiloeiros oficiais, colhidos automaticamente de fontes públicas — sites de leiloeiros, agregadores de leilão, o Portal Nacional de Contratações Públicas (PNCP) e a Receita Federal.</p>
  <p>O ALERTAS RR <strong>não é leilão</strong>: não recebe lances nem propostas, não intermedeia venda e não representa comitente, leiloeiro ou vendedor de nenhum bem aqui listado.</p>

  <h2><span>02</span>Natureza das informações</h2>
  <ol>
    <li>Cada lote é um resumo do que a fonte publicou no momento da coleta. Pode estar desatualizado, incompleto ou conter erro de leitura — lote suspenso ou cancelado, valor alterado, praça adiada.</li>
    <li>O documento que vale é o <strong>edital</strong> e a página oficial do leiloeiro ou do comitente. Antes de qualquer lance, cabe ao interessado conferir edital, matrícula, ônus, débitos, ocupação do imóvel e condições de pagamento.</li>
    <li>A posição no mapa é <strong>aproximada</strong>: é calculada automaticamente a partir do endereço anunciado, com base no OpenStreetMap. O alfinete tracejado indica local estimado pelo bairro ou pelo município. O mapa não serve para identificar o imóvel, seus limites ou confrontações.</li>
    <li>Nada nesta página é oferta, recomendação de investimento ou parecer jurídico.</li>
  </ol>

  <h2><span>03</span>Licença de uso</h2>
  <p>O titular concede ao usuário uma licença <strong>pessoal, gratuita, não exclusiva, intransferível e revogável</strong> para consultar a página em tela, para fins próprios. A licença não inclui nenhum direito de reprodução, distribuição ou exploração do conteúdo.</p>

  <h2><span>04</span>O que é proibido</h2>
  <p>Sem autorização prévia e por escrito do titular, é expressamente proibido:</p>
  <ol>
    <li><strong>Repassar a terceiros</strong> — copiar, reproduzir, republicar, vender, revender, ceder, emprestar, compartilhar ou de qualquer forma disponibilizar a outras pessoas, ainda que gratuitamente, a compilação, as listas, os alertas, o mapa ou qualquer parte do conteúdo organizado nesta página, inclusive por prints, encaminhamento de mensagens, grupos de WhatsApp ou Telegram, listas de transmissão, redes sociais, planilhas, e-mails, outros sites ou aplicativos;</li>
    <li>Repassar a terceiros os alertas recebidos por e-mail ou o acesso à área restrita;</li>
    <li>Extrair dados de forma automatizada (robôs, raspadores, scripts, crawlers), salvo a indexação comum de mecanismos de busca;</li>
    <li>Usar o conteúdo para montar serviço, base de dados, boletim ou produto concorrente, ou para fins comerciais de terceiros;</li>
    <li>Tentar acessar a área restrita sem autorização, sobrecarregar o servidor ou interferir no funcionamento da página;</li>
    <li>Retirar avisos, créditos ou a indicação de fonte de qualquer conteúdo.</li>
  </ol>
  <p>Indicar o <strong>endereço</strong> desta página a outra pessoa é permitido — copiar o conteúdo, não.</p>

  <h2><span>05</span>Propriedade intelectual</h2>
  <p>A seleção, a organização e a apresentação do conteúdo — a compilação e sua base de dados —, assim como o código, o layout, os textos próprios e o mapa, são protegidos pela Lei nº 9.610/1998 (art. 7º, XIII, e art. 87) e pela Lei nº 9.609/1998, e pertencem ao titular.</p>
  <p>Fotos, descrições, editais e marcas dos lotes pertencem às respectivas fontes, comitentes e leiloeiros. Aparecem aqui com a indicação da origem e o link para a página oficial, onde devem ser consultados.</p>

  <h2><span>06</span>Links e sites de terceiros</h2>
  <p>Os links levam a sites de terceiros, com termos e políticas próprios. O titular não responde pelo conteúdo, pela disponibilidade nem pelas práticas desses sites.</p>

  <h2><span>07</span>Responsabilidade</h2>
  <p>A página é oferecida no estado em que se encontra, sem garantia de disponibilidade contínua, completude ou atualidade. Na extensão permitida pela lei, o titular não responde por decisões tomadas com base nela, nem por perdas decorrentes de informação desatualizada, erro das fontes, falha de coleta ou indisponibilidade.</p>

  <h2><span>08</span>Descumprimento</h2>
  <p>O descumprimento destes Termos autoriza o titular a bloquear o acesso do responsável, a exigir a retirada do conteúdo copiado e a buscar a reparação dos danos, sem prejuízo das sanções civis e penais previstas na Lei nº 9.610/1998 (arts. 101 a 110) e no art. 184 do Código Penal.</p>

  <h2><span>09</span>Privacidade</h2>
  <ol>
    <li>A área pública não pede cadastro nem coleta dados pessoais do visitante, e não usa cookies de publicidade nem rastreadores. O único cookie é o de sessão da área restrita, usado só por quem entra nela.</li>
    <li>Como qualquer site, o servidor registra dados técnicos de acesso (endereço IP, data e hora), guardados pelo prazo do art. 15 do Marco Civil da Internet (Lei nº 12.965/2014).</li>
    <li>Ao abrir a página, o navegador busca as fontes de letra no Google Fonts e, no mapa, as imagens das ruas nos servidores do OpenStreetMap e a biblioteca do mapa (Leaflet) no cdnjs. Esses serviços recebem o endereço IP do visitante, conforme as políticas de cada um.</li>
    <li>Dados pessoais que eventualmente apareçam nos lotes (como número de processo) são os já tornados públicos pela fonte, em razão da publicidade do leilão, e são tratados só para essa finalidade (Lei nº 13.709/2018, art. 7º, § 3º). Quem quiser a retirada de um dado seu pode pedir pelo contato abaixo.</li>
  </ol>

  <h2><span>10</span>Alterações</h2>
  <p>Estes Termos podem ser alterados a qualquer tempo. Vale a versão publicada nesta página, com a data da última atualização.</p>

  <h2><span>11</span>Lei aplicável e foro</h2>
  <p>Aplica-se a lei brasileira. Fica eleito o foro da Comarca de Boa Vista/RR, salvo disposição legal em contrário.</p>

  <p class="assina"><b>Mayco Silva dos Santos</b> · Leiloeiro Público Oficial · JUCERR 006/17<br>
  Contato: <a href="mailto:contato@maycosantos.lel.br">contato@maycosantos.lel.br</a><br>
  Última atualização: <?= $atualizado ?></p>
</main>

</body>
</html>
