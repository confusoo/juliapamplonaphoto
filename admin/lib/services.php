<?php
// The service pages (/fotografia-restaurantes, …): texts, packages and questions.
// Starting prices are set in the Painel (Site → Preços) and stored with the portfolio.
require_once __DIR__ . '/site.php';

const SITE_SERVICES = [
    'restaurantes' => [
        'path' => '/fotografia-restaurantes',
        'category' => 'alimentos',
        'name' => 'Fotografia para restaurantes',
        'short' => 'Pratos, espaço e equipa para o menu, as apps de entrega, o Google e o Instagram.',
        'title' => 'Fotografia para restaurantes na Margem Sul e em Lisboa — Júlia Pamplona',
        'description' => 'Fotografia de pratos, espaço e equipa para restaurantes, cafés e marcas de comida na Margem Sul e em Lisboa. Fotos prontas para o menu, Uber Eats, Glovo, Bolt Food, Google e Instagram.',
        'kicker' => 'Restaurantes · cafés · marcas de comida',
        'h1' => 'Fotografia para restaurantes que *abre o apetite.*',
        'lead' => 'Fotografias de pratos, do espaço e da equipa que mostram o que torna a sua casa especial — prontas para o menu, as apps de entrega, o Google e as redes sociais. Na Margem Sul e em Lisboa.',
        'includes' => [
            ['Pratos e bebidas', 'Luz cuidada e uma composição simples que deixa a comida falar por si.'],
            ['Espaço e ambiente', 'A sala, a esplanada, os detalhes — o que faz alguém querer reservar mesa.'],
            ['Equipa e bastidores', 'A cozinha a trabalhar e as pessoas por trás de cada prato.'],
            ['Pronto para cada plataforma', 'Ficheiros nos formatos do Uber Eats, Glovo, Bolt Food, Google e Instagram.'],
        ],
        'packages' => [
            ['id' => 'restaurantes-menu', 'name' => 'Menu e apps de entrega', 'for' => 'Para lançar ou renovar o menu.',
             'items' => ['Fotografias dos pratos do menu', 'Luz e fundo consistentes em todo o menu', 'Ficheiros nos tamanhos de cada app de entrega']],
            ['id' => 'restaurantes-abertura', 'name' => 'Abertura ou novo espaço', 'for' => 'Para quem abre portas ou muda de cara.',
             'items' => ['Pratos em destaque', 'Espaço, ambiente e detalhes', 'Retratos da equipa', 'Fotos para o site, o Google e a imprensa']],
            ['id' => 'restaurantes-mensal', 'name' => 'Conteúdo mensal', 'for' => 'Para ter fotos novas todos os meses.',
             'items' => ['Uma sessão por mês', 'Pratos da época e novidades', 'Fotos para Instagram e campanhas', 'Agenda combinada com antecedência']],
        ],
        'steps' => [
            ['Conversa e lista', 'Falamos do menu, dos pratos que importam mais e de onde as fotos vão ser usadas.'],
            ['Sessão no restaurante', 'Fotografo no seu espaço, a um ritmo que respeita o serviço da casa.'],
            ['Entrega', 'Recebe as fotos editadas numa galeria online, nos tamanhos de cada plataforma.'],
        ],
        'prep' => [
            ['Escolha os pratos', 'Faça uma lista por ordem de prioridade: os mais pedidos, os da casa e os mais bonitos primeiro.'],
            ['Empratamento de sempre', 'Cada prato sai da cozinha como sairia para a mesa. O que o cliente vê na foto é o que recebe.'],
            ['Um horário calmo', 'Fora do serviço e, se possível, com luz natural — a meio da manhã ou a meio da tarde.'],
            ['Espaço pronto', 'Mesas limpas, sala arrumada e os detalhes que fazem a sua casa: a louça, as flores, o balcão.'],
            ['Onde vão ser usadas', 'Diga se as fotos são para o menu, as apps, o Google ou o Instagram, para saírem nos formatos certos.'],
        ],
        'deliverables' => [
            'Fotografias editadas em alta resolução',
            'Versões para Uber Eats, Glovo, Bolt Food, Google e Instagram',
            'Galeria online privada para ver, escolher e descarregar',
            'Utilização no site, redes sociais, apps de entrega, Google e menus',
        ],
        'faq' => [
            ['Quanto custa uma sessão para restaurante?', 'Depende do número de pratos e do que precisa: só o menu, o espaço ou a equipa. Peça um orçamento com o número aproximado de pratos e recebe uma proposta à medida.'],
            ['A sessão é feita no restaurante?', 'Sim, no seu espaço, na Margem Sul ou em Lisboa. Combinamos um horário que não atrapalhe o serviço.'],
            ['As fotografias servem para o Uber Eats, Glovo e Bolt Food?', 'Sim. As fotografias são entregues nos formatos de cada plataforma e prontas para o Google e as redes sociais.'],
            ['Onde posso usar as fotografias?', 'No site, nas redes sociais, nas apps de entrega, no Google e nos menus do seu negócio. Outros usos combinam-se no orçamento.'],
            ['O que tenho de preparar para a sessão?', 'Só os pratos, empratados como sairiam para a mesa, e o espaço arrumado. Nesta página tem um pequeno guia com tudo o que ajuda.'],
            ['Também fotografa o espaço e a equipa?', 'Sim. Além dos pratos, a sessão pode incluir a sala, a esplanada, os detalhes e retratos da equipa — ótimos para o site, o Google e a imprensa.'],
            ['Como recebo as fotografias?', 'Numa galeria online privada, onde pode ver as fotografias, marcar as favoritas e descarregar tudo de uma vez.'],
        ],
    ],
    'casais' => [
        'path' => '/casamentos-e-casais',
        'category' => 'casais',
        'name' => 'Casamentos e casais',
        'short' => 'Sessões de casal, casamentos e maternidade, com tempo para serem vocês.',
        'title' => 'Fotógrafa de casamentos e casais na Margem Sul e em Lisboa — Júlia Pamplona',
        'description' => 'Fotografia de casamentos, sessões de casal e maternidade na Margem Sul e em Lisboa. Fotografias naturais, sem poses forçadas, com sentimento.',
        'kicker' => 'Casamentos · casais · maternidade',
        'h1' => 'Casamentos e casais, *como vocês são.*',
        'lead' => 'Sessões de casal, casamentos e maternidade com tempo, conversa e espaço para serem vocês. Na Margem Sul, em Lisboa e onde a vossa história vos levar.',
        'includes' => [
            ['Sessões de casal', 'Uma tarde sem pressa, num lugar que diga alguma coisa aos dois.'],
            ['Casamentos', 'O dia contado do princípio ao fim, com atenção aos pequenos gestos.'],
            ['Maternidade', 'Os meses de espera guardados com calma e carinho.'],
        ],
        'packages' => [
            ['id' => 'casais-sessao', 'name' => 'Sessão de casal', 'for' => 'Para guardar este capítulo.', 'items' => ['Sessão ao ar livre', 'Escolha do lugar e da luz em conjunto', 'Galeria online com as fotos editadas']],
            ['id' => 'casais-casamento', 'name' => 'Casamento', 'for' => 'Para o dia todo, ou só o essencial.', 'items' => ['Preparativos, cerimónia e festa', 'Conversa prévia para conhecer o dia', 'Galeria online para partilhar com a família']],
            ['id' => 'casais-maternidade', 'name' => 'Maternidade', 'for' => 'Para a espera e para quem chega.', 'items' => ['Sessão ao ar livre ou em casa', 'Ritmo tranquilo', 'Galeria online com as fotos editadas']],
        ],
        'faq' => [
            ['Fotografa casamentos fora de Lisboa e da Margem Sul?', 'Sim. Conte onde vai ser e a Júlia diz-lhe como pode acompanhar o dia.'],
            ['Não somos nada fotogénicos. Faz mal?', 'De todo. As sessões são uma conversa: a Júlia guia quando é preciso e deixa os momentos acontecerem.'],
            ['Como marcamos?', 'Peça um orçamento com a data e o local. Com a data confirmada, fica reservada.'],
        ],
    ],
    'retratos' => [
        'path' => '/retratos',
        'category' => 'retratos',
        'name' => 'Retratos',
        'short' => 'Retratos pessoais e profissionais, naturais e expressivos.',
        'title' => 'Fotografia de retrato na Margem Sul e em Lisboa — Júlia Pamplona',
        'description' => 'Retratos pessoais e profissionais na Margem Sul e em Lisboa: para o LinkedIn, o site, a imprensa ou só para si. Naturais, expressivos e sem poses forçadas.',
        'kicker' => 'Pessoais · profissionais',
        'h1' => 'Retratos que *parecem consigo.*',
        'lead' => 'Retratos pessoais e profissionais para o LinkedIn, o site, a imprensa ou só para guardar. Ao ar livre ou num espaço seu, na Margem Sul e em Lisboa.',
        'includes' => [
            ['Retrato pessoal', 'Para guardar quem é agora, com calma e sem poses forçadas.'],
            ['Retrato profissional', 'Para o LinkedIn, o site, a imprensa ou uma candidatura.'],
            ['Equipas', 'Retratos coerentes de toda a equipa para o site da empresa.'],
        ],
        'packages' => [
            ['id' => 'retratos-pessoal', 'name' => 'Retrato pessoal', 'for' => 'Para si.', 'items' => ['Sessão ao ar livre', 'Várias trocas de roupa e de lugar', 'Galeria online com as fotos editadas']],
            ['id' => 'retratos-profissional', 'name' => 'Retrato profissional', 'for' => 'Para o seu trabalho.', 'items' => ['Sessão curta e objetiva', 'Fotos para LinkedIn, site e imprensa', 'Formatos prontos a usar']],
        ],
        'faq' => [
            ['Onde é feita a sessão?', 'Ao ar livre na Margem Sul ou em Lisboa, ou num espaço seu. Escolhemos o lugar juntos.'],
            ['Fotografa equipas de empresas?', 'Sim. Peça um orçamento com o número de pessoas e a Júlia propõe um formato.'],
        ],
    ],
    'visual' => [
        'path' => '/identidade-visual',
        'category' => 'visual',
        'name' => 'Identidade visual',
        'short' => 'Imagens para marcas, projetos e negócios com uma história para contar.',
        'title' => 'Fotografia para identidade visual e marcas — Júlia Pamplona',
        'description' => 'Fotografia para identidade visual de marcas e pequenos negócios na Margem Sul e em Lisboa: produto, espaço, pessoas e bastidores com um olhar editorial.',
        'kicker' => 'Marcas · pequenos negócios · projetos',
        'h1' => 'Imagens para marcas *com história.*',
        'lead' => 'Fotografia para marcas e pequenos negócios: produto, espaço, pessoas e bastidores, com um olhar editorial e coerente com a sua identidade.',
        'includes' => [
            ['Produto', 'O que vende, mostrado com cuidado e coerência.'],
            ['Pessoas e bastidores', 'Quem faz a marca e como trabalha.'],
            ['Banco de imagens da marca', 'Um conjunto de fotos pronto para o site, as redes e as campanhas.'],
        ],
        'packages' => [
            ['id' => 'visual-marca', 'name' => 'Sessão de marca', 'for' => 'Para lançar ou renovar a imagem.', 'items' => ['Conversa sobre a identidade da marca', 'Produto, pessoas e espaço', 'Banco de imagens para site e redes']],
        ],
        'faq' => [
            ['Trabalha com designers e agências?', 'Sim. A Júlia pode seguir as orientações da identidade visual que já existe.'],
            ['Que negócios fotografa?', 'Pequenos negócios, restaurantes, marcas de produto e projetos pessoais com uma história para contar.'],
        ],
    ],
];

/**
 * A service with the texts edited in the Painel (Site → Serviços) in place of the originals.
 * On English pages: the texts of i18n.php (the Painel edits are Portuguese); prices and the calculator are shared.
 */
function services_get(string $slug, ?array $portfolio = null): array {
    $s = SITE_SERVICES[$slug] + ['prep' => [], 'deliverables' => [], 'estimator' => null];
    $edited = ($portfolio ?? site_portfolio())['serviceCopy'][$slug] ?? [];
    if (site_lang() === 'en') {
        $en = SITE_SERVICES_EN[$slug];
        $packages = [];
        foreach ($s['packages'] as $i => $pk) $packages[] = ($en['packages'][$i] ?? []) + $pk;
        $s = array_merge($s, ['steps' => [], 'prep' => [], 'deliverables' => []], $en, ['packages' => $packages]);
        if (!empty($edited['estimator'])) $s['estimator'] = $edited['estimator'];
        return $s;
    }
    foreach (['kicker', 'h1', 'lead', 'includes', 'steps', 'faq', 'prep', 'deliverables', 'estimator'] as $k) {
        if (!empty($edited[$k])) $s[$k] = $edited[$k];
    }
    return $s;
}

/** Testimonials shown on a service page: that service's first, then the general ones. */
function services_testimonials(array $portfolio, string $slug = '', int $max = 3): array {
    $shown = array_values(array_filter((array)($portfolio['testimonials'] ?? []), fn($t) => ($t['visible'] ?? true) !== false));
    $mine = array_filter($shown, fn($t) => ($t['service'] ?? '') === $slug && $slug !== '');
    $general = array_filter($shown, fn($t) => ($t['service'] ?? '') === '');
    return array_slice(array_values($slug === '' ? $shown : array_merge($mine, $general)), 0, $max);
}

/** Every package's id, for validating prices set in the Painel. */
function services_package_ids(): array {
    $ids = [];
    foreach (SITE_SERVICES as $s) foreach ($s['packages'] as $p) $ids[] = $p['id'];
    return $ids;
}

/** Starting price (whole euros) set in the Painel, or null. */
function services_price(array $portfolio, string $packageId): ?int {
    $v = $portfolio['prices'][$packageId] ?? null;
    return is_int($v) && $v > 0 ? $v : null;
}

/** The page of a service in the language of the page being built. */
function services_path(string $slug): string { return site_path(SITE_SERVICES[$slug]['path']); }
function services_url(string $slug): string { return SITE_URL . services_path($slug); }
function services_name(string $slug): string { return site_lang() === 'en' ? SITE_SERVICES_EN[$slug]['name'] : SITE_SERVICES[$slug]['name']; }

/** The restaurant calculator: base + per dish, plus the space and the team when chosen. */
function services_estimate(array $est, int $dishes, bool $space = false, bool $team = false): int {
    return (int)($est['base'] ?? 0) + (int)($est['perDish'] ?? 0) * max(1, $dishes)
        + ($space ? (int)($est['space'] ?? 0) : 0) + ($team ? (int)($est['team'] ?? 0) : 0);
}

/** 1640 -> "1 640 €" with non-breaking spaces, as the calculator's script writes it. */
function services_eur(int $n): string { return number_format($n, 0, ',', "\u{00A0}") . "\u{00A0}€"; }

/** "*texto*" -> <em>texto</em>, everything else escaped. */
function services_em(string $text): string {
    return preg_replace('/\*([^*]+)\*/u', '<em>$1</em>', htmlspecialchars($text, ENT_QUOTES, 'UTF-8'));
}

function services_plain(string $text): string { return str_replace('*', '', $text); }
