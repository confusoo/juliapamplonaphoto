<?php
// The English version of the public site: its paths, the words shared by every page,
// the home page's texts and the service pages in English.
// Portuguese stays the main language (/, /fotografia-restaurantes, …); English lives under /en/.
// The texts edited in the Painel are Portuguese, so the English pages use the texts below.

/** Portuguese path => English path, for every page that exists in both languages. */
const SITE_EN_PATHS = [
    '/' => '/en/',
    '/fotografia-restaurantes' => '/en/restaurant-photography-lisbon',
    '/casamentos-e-casais' => '/en/wedding-photographer-lisbon',
    '/retratos' => '/en/portrait-photographer-lisbon',
    '/identidade-visual' => '/en/brand-photography-lisbon',
    '/sobre' => '/en/about',
    '/contacto' => '/en/contact',
    '/pedir-orcamento' => '/en/quote',
];

/** Photo categories in English (by id; a category added in the Painel keeps its own name). */
const SITE_CATEGORY_EN = ['casais' => 'Couples', 'retratos' => 'Portraits', 'alimentos' => 'Food', 'visual' => 'Brand'];

/** The language of the page being built: 'pt' (default) or 'en'. */
function site_lang(?string $set = null): string {
    static $lang = 'pt';
    if ($set !== null) $lang = $set === 'en' ? 'en' : 'pt';
    return $lang;
}

/** The Portuguese or the English words, for the page being built. */
function tr(string $pt, string $en): string { return site_lang() === 'en' ? $en : $pt; }

/** A Portuguese path in the language of the page ("/sobre" -> "/en/about" on English pages). */
function site_path(string $ptPath): string {
    return site_lang() === 'en' ? (SITE_EN_PATHS[$ptPath] ?? $ptPath) : $ptPath;
}

/** ['pt' => path, 'en' => path] for a page that exists in both languages, else null. */
function site_alternates(string $path): ?array {
    if (isset(SITE_EN_PATHS[$path])) return ['pt' => $path, 'en' => SITE_EN_PATHS[$path]];
    $pt = array_search($path, SITE_EN_PATHS, true);
    return $pt === false ? null : ['pt' => $pt, 'en' => $path];
}

/** <link rel="alternate" hreflang> for both languages (x-default: Portuguese). */
function site_hreflang_links(string $path): string {
    $alt = site_alternates($path);
    if (!$alt) return '';
    $e = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    return '<link rel="alternate" hreflang="pt-PT" href="' . $e(SITE_URL . $alt['pt']) . '">'
        . '<link rel="alternate" hreflang="en" href="' . $e(SITE_URL . $alt['en']) . '">'
        . '<link rel="alternate" hreflang="x-default" href="' . $e(SITE_URL . $alt['pt']) . '">';
}

/** The link to the same page in the other language. */
function site_lang_switch(string $path, string $class = 'lang-switch'): string {
    $alt = site_alternates($path) ?? ['pt' => '/', 'en' => '/en/'];
    return site_lang() === 'en'
        ? '<a class="' . $class . '" href="' . htmlspecialchars($alt['pt'], ENT_QUOTES, 'UTF-8') . '" hreflang="pt-PT" lang="pt-PT" title="Ver em português">PT</a>'
        : '<a class="' . $class . '" href="' . htmlspecialchars($alt['en'], ENT_QUOTES, 'UTF-8') . '" hreflang="en" lang="en" title="View in English">EN</a>';
}

function site_category_label(string $id, string $label): string {
    return site_lang() === 'en' ? (SITE_CATEGORY_EN[$id] ?? $label) : $label;
}

const SITE_TITLE_EN = 'Júlia Pamplona — Photographer in Lisbon: Weddings, Portraits, Restaurants';
const SITE_DESCRIPTION_EN = 'Photographer in Lisbon and the Margem Sul, Portugal: weddings, couples, portraits, restaurant and food photography, and brand photography. Natural photographs with feeling. Sessions in English or Portuguese.';

/**
 * The home page in English: exact pieces of index.html and their translation.
 * tests/test_i18n.php checks that every piece is still in index.html, so a change
 * to the template that would leave Portuguese on the English page fails the tests.
 */
const SITE_HOME_EN = [
    '<html lang="pt-PT">' => '<html lang="en">',
    'aria-label="Júlia Pamplona, início"' => 'aria-label="Júlia Pamplona, home"',
    'aria-label="Navegação principal"' => 'aria-label="Main navigation"',
    '>Trabalho</a>' => '>Work</a>',
    '>Serviços</a>' => '>Services</a>',
    '>Sobre</a>' => '>About</a>',
    '>Contacto</a>' => '>Contact</a>',
    '>Histórias</a>' => '>Stories</a>',
    '>Vamos conversar <span data-keep>' => ">Let's talk <span data-keep>",
    'aria-label="Abrir menu"' => 'aria-label="Open menu"',
    '<small>Margem Sul · Lisboa</small>' => '<small>Lisbon · Margem Sul</small>',
    '<a class="lang-switch" href="/en/" hreflang="en" lang="en" title="View in English">EN</a>'
        => '<a class="lang-switch" href="/" hreflang="pt-PT" lang="pt-PT" title="Ver em português">PT</a>',
    'alt="Casal abraçado ao pôr do sol junto ao mar"' => 'alt="Couple embracing at sunset by the sea"',
    ' Fotografia com sentimento</p>' => ' Photographer in Lisbon</p>',
    '<h1 id="hero-title">O que se sente<br>merece <em>ser guardado.</em></h1>' => '<h1 id="hero-title">What you feel<br>deserves <em>to be kept.</em></h1>',
    '<p>Histórias de amor, de pessoas<br>e de tudo o que nos aproxima.</p>' => '<p>Love stories, people<br>and everything that brings us closer.</p>',
    'aria-label="Explorar o portefólio"' => 'aria-label="Explore the portfolio"',
    '<p class="hero-services">Casamentos, sessões e fotografia para restaurantes e marcas — Margem Sul e Lisboa.</p>'
        => '<p class="hero-services">Weddings, couple sessions, portraits and restaurant photography — Lisbon and the Margem Sul. In English or Portuguese.</p>',
    '>Pedir orçamento <span data-keep>' => '>Get a quote <span data-keep>',
    '>Ver o trabalho <span data-keep>' => '>See the work <span data-keep>',
    '<span>Margem Sul & Lisboa</span>' => '<span>Lisbon & Margem Sul</span>',
    'JÚLIA PAMPLONA · FOTOGRAFIA' => 'JÚLIA PAMPLONA · PHOTOGRAPHY',
    '<span>01 / PORTFÓLIO</span><span>IMAGENS FEITAS PARA SENTIR</span>' => '<span>01 / PORTFOLIO</span><span>IMAGES MADE TO BE FELT</span>',
    '<h2>Um olhar atento<br>ao que <em>é real.</em></h2>' => '<h2>A close eye<br>on what <em>is real.</em></h2>',
    '<p>Entre a luz que muda e os instantes que passam, encontro beleza nas histórias que merecem ficar. Sem poses perfeitas. Com espaço para serem vocês.</p>'
        => '<p>Between shifting light and passing moments, I find beauty in the stories worth keeping. No perfect poses. Room for you to be yourselves.</p>',
    'aria-label="Filtrar fotografias"' => 'aria-label="Filter photographs"',
    '<span>Um pequeno recorte do meu olhar.</span>' => '<span>A small glimpse of how I see.</span>',
    '>Ver mais no Instagram <span data-keep>' => '>See more on Instagram <span data-keep>',
    '<p>Não é sobre ficar perfeito.<br>É sobre <em>ser vosso.</em></p>' => "<p>It's not about looking perfect.<br>It's about <em>being yours.</em></p>",
    '<span class="manifesto-sub">A memória também tem textura, movimento e luz.</span>' => '<span class="manifesto-sub">Memory has texture, movement and light too.</span>',
    'AMOR EM MOVIMENTO' => 'LOVE IN MOTION',
    'GENTE DE VERDADE' => 'REAL PEOPLE',
    'LUZ QUE FICA' => 'LIGHT THAT STAYS',
    'HISTÓRIAS COM ALMA' => 'STORIES WITH SOUL',
    '<span>02 / SERVIÇOS</span><span>O QUE POSSO FOTOGRAFAR</span>' => '<span>02 / SERVICES</span><span>WHAT I PHOTOGRAPH</span>',
    '<h2>Do primeiro prato<br>ao <em>“sim”.</em></h2>' => '<h2>From the first dish<br>to <em>“I do”.</em></h2>',
    '<p>Fotografia para restaurantes e marcas, casamentos, casais e retratos — na Margem Sul e em Lisboa.</p>'
        => '<p>Photography for restaurants and brands, weddings, couples and portraits — in Lisbon and the Margem Sul.</p>',
    '<h3>Restaurantes e marcas de comida</h3><p>Pratos, espaço e equipa para o menu, as apps de entrega, o Google e o Instagram.</p>'
        => '<h3>Restaurants and food brands</h3><p>Dishes, dining room and team for your menu, delivery apps, Google and Instagram.</p>',
    '<h3>Casamentos e casais</h3><p>Sessões de casal, casamentos e maternidade, com tempo para serem vocês.</p>'
        => '<h3>Weddings and couples</h3><p>Couple sessions, weddings and maternity, with time to be yourselves.</p>',
    '<h3>Retratos</h3><p>Pessoais e profissionais, naturais e expressivos.</p>' => '<h3>Portraits</h3><p>Personal and professional, natural and expressive.</p>',
    '<h3>Identidade visual</h3><p>Imagens para marcas e pequenos negócios com uma história para contar.</p>'
        => '<h3>Brand photography</h3><p>Images for brands and small businesses with a story to tell.</p>',
    '<span>03 / QUEM ESTÁ ATRÁS DA CÂMARA</span><span>OLÁ, SOU A JÚLIA</span>' => "<span>03 / BEHIND THE CAMERA</span><span>HI, I'M JÚLIA</span>",
    'alt="Júlia com a câmara durante uma sessão fotográfica"' => 'alt="Júlia with her camera during a photo session"',
    '<span class="image-stamp">por detrás<br>da lente ' => '<span class="image-stamp">behind<br>the lens ',
    '<h2>Gosto de gente.<br>De histórias.<br>De <em>sentir primeiro.</em></h2>' => '<h2>I like people.<br>Stories.<br>And <em>feeling first.</em></h2>',
    '<p>Acredito que as fotografias mais bonitas começam quando deixamos de pensar na câmara. Gosto de conversas sem pressa, de gargalhadas inesperadas e da luz que aparece mesmo quando não estávamos à espera.</p>'
        => '<p>I believe the most beautiful photographs begin when we stop thinking about the camera. I like unhurried conversations, unexpected laughter and the light that shows up when nobody was expecting it.</p>',
    '<p>Fotografo casais, retratos, alimentos e identidades visuais na Margem Sul e em Lisboa — com curiosidade, cuidado e espaço para cada história ser sua.</p>'
        => '<p>I photograph couples, weddings, portraits, restaurants and brands in Lisbon and the Margem Sul — with curiosity, care and room for every story to be your own. Sessions in English or Portuguese.</p>',
    '>Um pouco mais sobre mim <span data-keep>' => '>A little more about me <span data-keep>',
    '<span>04 / SEM RECEITAS</span><span>UM PROCESSO LEVE, DO INÍCIO AO FIM</span>' => '<span>04 / NO FORMULAS</span><span>AN EASY PROCESS, FROM START TO FINISH</span>',
    '<h2>Vamos fazer<br>isto <em>com calma.</em></h2>' => "<h2>Let's take<br>it <em>slowly.</em></h2>",
    '<p>Uma sessão começa muito antes da fotografia. Começa numa conversa, numa ideia, num “e se?”.</p>'
        => '<p>A session starts long before the photographs. It starts with a conversation, an idea, a “what if?”.</p>',
    '<h3>Contas-me a ideia</h3><p>Falamos sobre o que imaginas, o que gostas e aquilo que queres guardar.</p>'
        => '<h3>You tell me the idea</h3><p>We talk about what you imagine, what you like and what you want to keep.</p>',
    '<h3>Encontramos o lugar</h3><p>Escolhemos a luz, o cenário e o ritmo que fazem sentido para ti.</p>'
        => '<h3>We find the place</h3><p>We choose the light, the setting and the pace that feel right for you.</p>',
    '<h3>Deixamos acontecer</h3><p>Eu guio quando é preciso e desapareço quando o momento pede espaço.</p>'
        => '<h3>We let it happen</h3><p>I guide when it helps and step back when the moment needs space.</p>',
    ' 05 / O PRÓXIMO CAPÍTULO</p>' => ' 05 / THE NEXT CHAPTER</p>',
    '<h2>Há uma história<br>à espera de <em>ser vista.</em></h2>' => "<h2>There's a story<br>waiting <em>to be seen.</em></h2>",
    '<p class="contact-note">Se te revês nisto, escreve-me. Começamos por uma conversa.</p>'
        => "<p class=\"contact-note\">If this feels like you, write to me. We'll start with a conversation.</p>",
    '>Vamos falar no Instagram <span data-keep>' => '>Message me on Instagram <span data-keep>',
    '>Ou peça um orçamento pelo formulário <span data-keep>' => '>Or ask for a quote with the form <span data-keep>',
    '<span class="contact-side">MARGEM SUL · LISBOA</span>' => '<span class="contact-side">LISBON · MARGEM SUL</span>',
    '<span>Fotografia para sentir, hoje e daqui a muito tempo.</span>' => '<span>Photography to feel, today and for a long time to come.</span>',
    'aria-label="Serviços"' => 'aria-label="Services"',
    '>Restaurantes</a>' => '>Restaurants</a>',
    '>Casamentos e casais</a>' => '>Weddings and couples</a>',
    '>Retratos</a>' => '>Portraits</a>',
    '>Identidade visual</a>' => '>Brand photography</a>',
    'aria-label="Informação"' => 'aria-label="Information"',
    '>Pedir orçamento</a>' => '>Get a quote</a>',
    '>Termos e privacidade</a>' => '>Terms and privacy (Portuguese)</a>',
    'aria-label="Fotografia ampliada"' => 'aria-label="Enlarged photograph"',
    'aria-label="Fechar fotografia"' => 'aria-label="Close photograph"',
    'aria-label="Fotografia anterior"' => 'aria-label="Previous photograph"',
    'aria-label="Fotografia seguinte"' => 'aria-label="Next photograph"',
    'href="/fotografia-restaurantes"' => 'href="/en/restaurant-photography-lisbon"',
    'href="/casamentos-e-casais"' => 'href="/en/wedding-photographer-lisbon"',
    'href="/retratos"' => 'href="/en/portrait-photographer-lisbon"',
    'href="/identidade-visual"' => 'href="/en/brand-photography-lisbon"',
    'href="/sobre"' => 'href="/en/about"',
    'href="/contacto"' => 'href="/en/contact"',
    'href="/pedir-orcamento"' => 'href="/en/quote"',
];

/** The service pages in English. Same order of packages as SITE_SERVICES (their ids and prices are shared). */
const SITE_SERVICES_EN = [
    'restaurantes' => [
        'path' => '/en/restaurant-photography-lisbon',
        'name' => 'Restaurant photography',
        'short' => 'Dishes, dining room and team for your menu, delivery apps, Google and Instagram.',
        'title' => 'Restaurant & Food Photographer in Lisbon — Júlia Pamplona',
        'description' => 'Restaurant and food photography in Lisbon and the Margem Sul: dishes, dining room and team, ready for your menu, Uber Eats, Glovo, Bolt Food, Google and Instagram. Sessions in English or Portuguese.',
        'kicker' => 'Restaurants · cafés · food brands',
        'h1' => 'Restaurant photography in Lisbon that *makes people hungry.*',
        'lead' => 'Photographs of your dishes, your dining room and your team that show what makes your place special — ready for the menu, delivery apps, Google and social media. In Lisbon and the Margem Sul.',
        'includes' => [
            ['Dishes and drinks', 'Careful light and a simple composition that let the food speak for itself.'],
            ['Space and atmosphere', 'The dining room, the terrace, the details — what makes someone want to book a table.'],
            ['Team and behind the scenes', 'The kitchen at work and the people behind every dish.'],
            ['Ready for every platform', 'Files in the formats Uber Eats, Glovo, Bolt Food, Google and Instagram ask for.'],
        ],
        'packages' => [
            ['name' => 'Menu and delivery apps', 'for' => 'To launch or refresh your menu.',
             'items' => ['Photographs of the dishes on your menu', 'Consistent light and background across the whole menu', 'Files sized for each delivery app']],
            ['name' => 'Opening or new space', 'for' => 'For a new opening or a new look.',
             'items' => ['Signature dishes', 'Space, atmosphere and details', 'Team portraits', 'Photos for your website, Google and the press']],
            ['name' => 'Monthly content', 'for' => 'Fresh photos every month.',
             'items' => ['One session a month', 'Seasonal dishes and new items', 'Photos for Instagram and campaigns', 'Dates agreed in advance']],
        ],
        'steps' => [
            ['Conversation and shot list', 'We talk about the menu, the dishes that matter most and where the photos will be used.'],
            ['Session at your restaurant', 'I photograph in your space, at a pace that respects your service.'],
            ['Delivery', 'You receive the edited photos in an online gallery, sized for each platform.'],
        ],
        'prep' => [
            ['Choose the dishes', 'Make a list in order of priority: best sellers, house specials and the most beautiful first.'],
            ['Plate as usual', 'Each dish leaves the kitchen as it would for a guest. What customers see in the photo is what they get.'],
            ['A quiet time', 'Outside service hours and, if possible, with daylight — mid-morning or mid-afternoon.'],
            ['Space ready', 'Clean tables, a tidy room and the details that make your place: the tableware, the flowers, the counter.'],
            ['Where the photos will go', 'Say whether the photos are for the menu, the apps, Google or Instagram, so they come in the right formats.'],
        ],
        'deliverables' => [
            'Edited high-resolution photographs',
            'Versions for Uber Eats, Glovo, Bolt Food, Google and Instagram',
            'A private online gallery to view, choose and download',
            'Use on your website, social media, delivery apps, Google and menus',
        ],
        'faq' => [
            ['How much does a restaurant photo session cost?', 'It depends on the number of dishes and what you need: just the menu, or the space and the team too. Ask for a quote with the approximate number of dishes and you will receive a tailored proposal.'],
            ['Is the session done at the restaurant?', "Yes, in your space, in Lisbon or the Margem Sul. We agree on a time that doesn't get in the way of service."],
            ['Do the photos work for Uber Eats, Glovo and Bolt Food?', "Yes. The photos are delivered in each platform's formats and ready for Google and social media."],
            ['Where can I use the photographs?', 'On your website, social media, delivery apps, Google and your menus. Other uses are agreed in the quote.'],
            ['What do I need to prepare?', 'Just the dishes, plated as they would go to the table, and a tidy space. There is a short guide on this page with everything that helps.'],
            ['Do you also photograph the space and the team?', 'Yes. Besides the dishes, the session can include the dining room, the terrace, the details and team portraits — great for your website, Google and the press.'],
            ['How do I receive the photographs?', 'In a private online gallery, where you can view the photos, mark favourites and download everything at once.'],
            ['Can we work in English?', 'Yes. Júlia works with clients in English and in Portuguese.'],
        ],
    ],
    'casais' => [
        'path' => '/en/wedding-photographer-lisbon',
        'name' => 'Weddings and couples',
        'short' => 'Couple sessions, weddings and maternity, with time to be yourselves.',
        'title' => 'Wedding & Couple Photographer in Lisbon — Júlia Pamplona',
        'description' => 'Wedding, couple and maternity photography in Lisbon and the Margem Sul. Natural, unposed photographs with feeling. Sessions in English or Portuguese.',
        'kicker' => 'Weddings · couples · maternity',
        'h1' => 'Wedding and couple photography in Lisbon, *just as you are.*',
        'lead' => 'Couple sessions, weddings and maternity with time, conversation and room to be yourselves. In Lisbon, the Margem Sul and wherever your story takes you.',
        'includes' => [
            ['Couple sessions', 'An unhurried afternoon somewhere that means something to you both.'],
            ['Weddings', 'The day told from beginning to end, with attention to the small gestures.'],
            ['Maternity', 'The months of waiting, kept with calm and care.'],
        ],
        'packages' => [
            ['name' => 'Couple session', 'for' => 'To keep this chapter.', 'items' => ['Outdoor session', 'Place and light chosen together', 'Online gallery with the edited photos']],
            ['name' => 'Wedding', 'for' => 'For the whole day, or just the essentials.', 'items' => ['Getting ready, ceremony and party', 'A conversation beforehand to get to know the day', 'Online gallery to share with family']],
            ['name' => 'Maternity', 'for' => "For the waiting and for who's on the way.", 'items' => ['Outdoors or at home', 'A relaxed pace', 'Online gallery with the edited photos']],
        ],
        'faq' => [
            ['Do you photograph weddings outside Lisbon?', 'Yes. Tell Júlia where it will be and she will let you know how she can be there.'],
            ["We're not photogenic at all. Does that matter?", 'Not at all. Sessions are a conversation: Júlia guides when it helps and lets moments happen.'],
            ['How do we book?', 'Ask for a quote with the date and the place. Once the date is confirmed, it is reserved for you.'],
            ['Can we plan everything in English?', 'Yes. Júlia works in English and in Portuguese, from the first message to the gallery.'],
        ],
    ],
    'retratos' => [
        'path' => '/en/portrait-photographer-lisbon',
        'name' => 'Portraits',
        'short' => 'Personal and professional portraits, natural and expressive.',
        'title' => 'Portrait & Headshot Photographer in Lisbon — Júlia Pamplona',
        'description' => 'Personal portraits and professional headshots in Lisbon and the Margem Sul: for LinkedIn, your website, the press or just for you. Natural and expressive, never stiff.',
        'kicker' => 'Personal · professional',
        'h1' => 'Portraits in Lisbon that *look like you.*',
        'lead' => 'Personal and professional portraits for LinkedIn, your website, the press or simply to keep. Outdoors or in your own space, in Lisbon and the Margem Sul.',
        'includes' => [
            ['Personal portraits', 'To remember who you are now, calmly and without forced poses.'],
            ['Professional headshots', 'For LinkedIn, your website, the press or an application.'],
            ['Teams', 'Consistent portraits of the whole team for your company website.'],
        ],
        'packages' => [
            ['name' => 'Personal portrait', 'for' => 'For you.', 'items' => ['Outdoor session', 'Several outfit and location changes', 'Online gallery with the edited photos']],
            ['name' => 'Professional portrait', 'for' => 'For your work.', 'items' => ['A short, focused session', 'Photos for LinkedIn, your website and the press', 'Formats ready to use']],
        ],
        'faq' => [
            ['Where does the session take place?', 'Outdoors in Lisbon or the Margem Sul, or in your own space. We choose the place together.'],
            ['Do you photograph company teams?', 'Yes. Ask for a quote with the number of people and Júlia will suggest a format.'],
        ],
    ],
    'visual' => [
        'path' => '/en/brand-photography-lisbon',
        'name' => 'Brand photography',
        'short' => 'Images for brands, projects and businesses with a story to tell.',
        'title' => 'Brand Photographer in Lisbon for Small Businesses — Júlia Pamplona',
        'description' => 'Brand photography for small businesses in Lisbon and the Margem Sul: products, spaces, people and behind the scenes, with an editorial eye that fits your visual identity.',
        'kicker' => 'Brands · small businesses · projects',
        'h1' => 'Brand photography *with a story.*',
        'lead' => 'Photography for brands and small businesses: product, space, people and behind the scenes, with an editorial eye that fits your identity.',
        'includes' => [
            ['Product', 'What you sell, shown with care and consistency.'],
            ['People and behind the scenes', 'Who makes the brand and how they work.'],
            ['Brand image library', 'A set of photos ready for your website, social media and campaigns.'],
        ],
        'packages' => [
            ['name' => 'Brand session', 'for' => 'To launch or refresh your image.', 'items' => ['A conversation about your brand identity', 'Product, people and space', 'Image library for your website and social media']],
        ],
        'faq' => [
            ['Do you work with designers and agencies?', 'Yes. Júlia can follow the guidelines of an existing visual identity.'],
            ['What kind of businesses do you photograph?', 'Small businesses, restaurants, product brands and personal projects with a story to tell.'],
        ],
    ],
];

/** Words of photo captions ("Casais · Lisboa"), for photos without an English caption in the Painel. script.js has the same list. */
const SITE_NOTE_EN = [
    'Casais' => 'Couples', 'Casal' => 'Couple', 'Casamento' => 'Wedding', 'Retrato' => 'Portrait', 'Retratos' => 'Portraits',
    'Alimentos' => 'Food', 'Maternidade' => 'Maternity', 'Bastidores' => 'Behind the scenes', 'Olhar editorial' => 'Editorial',
    'Hora dourada' => 'Golden hour', 'Ao ar livre' => 'Outdoors', 'Em casa' => 'At home', 'Estúdio' => 'Studio', 'Exterior' => 'Outdoors',
    'História real' => 'A real story', 'Lisboa' => 'Lisbon', 'Londres' => 'London', 'Restaurante' => 'Restaurant', 'Identidade visual' => 'Brand',
];

function site_note_en(string $note): string {
    if ($note === '') return '';
    return implode(' · ', array_map(fn($part) => SITE_NOTE_EN[trim($part)] ?? trim($part), explode('·', $note)));
}

/** A photo's title, note (caption) or alt in the page's language. English: the Painel's English text, else the Portuguese one. */
function site_photo_text(array $p, string $key): string {
    $pt = (string)($p[$key] ?? '');
    if (site_lang() !== 'en') return $pt;
    $en = trim((string)($p[$key . 'En'] ?? ''));
    if ($en !== '') return $en;
    return $key === 'note' ? site_note_en($pt) : $pt;
}
