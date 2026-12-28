<?php
// Offline-Test 1AB Spamschutz (Kern ohne WordPress): php tests/test-spamschutz.php
// Hinweis: Die Lern-Beispiele sind erfundene Texte. Sie prüfen, dass die Technik arbeitet – nicht, wie gut der Filter auf echten Seiten ist. Das zeigt erst der Beobachtungsmodus.
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
require dirname( __DIR__ ) . '/spamschutz/inc/core.php';

$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FEHLER ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }

const SALT = 777;
/** Eingabe wie von einem echten Besucher: gültiger Browser-Token, Eingaben, genug Zeit, Referer von der eigenen Seite */
function human( $content, $extra = array() ) {
	$e = 42000; $k = 35; $p = 9;
	$tok = '2.' . $e . '.' . $k . '.' . $p . '.' . ABSPAM_Signals::token_checksum( $e, $k, $p, SALT );
	return array_merge( array( 'author' => 'Marion', 'email' => 'marion@example.de', 'url' => '', 'content' => $content, 'type' => 'comment', 'hp' => false, 'tok' => $tok, 'api' => false, 'level' => '',
		'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/126 Safari/537.36', 'lang' => 'de-DE,de;q=0.9', 'ref_host' => 'schneckenhilfe.de', 'site_host' => 'schneckenhilfe.de' ), $extra );
}
$ctx = array( 'salt' => SALT, 'rate10' => 0, 'rate60' => 0, 'ip_spam' => 0, 'email_spam' => 0, 'email_ham' => 0, 'dup' => 0 );
$o   = abspam_defaults();

/* ---------- Textwerkzeuge ---------- */
ok( ABSPAM_Text::link_count( 'Hier http://a.de/x und <a href="http://a.de/x">dort</a> und www.b.com' ) === 2, 'Links werden ohne Doppelte gezählt' );
ok( ABSPAM_Text::host( 'https://www.Beispiel.de/pfad?x=1' ) === 'beispiel.de', 'Host ohne www, kleingeschrieben' );
ok( ABSPAM_Text::host( 'beispiel.de' ) === 'beispiel.de', 'Host ohne Schema' );
ok( ABSPAM_Text::link_hosts( '[url=http://spam.xyz/a]klick[/url]' ) === array( 'spam.xyz' ), 'BBCode-Link wird erkannt' );
$sc = ABSPAM_Text::scripts( 'Привет, это очень хороший сайт' );
ok( $sc['cyrillic'] / $sc['total'] > 0.9, 'Kyrillische Schrift wird erkannt' );
ok( ABSPAM_Text::norm( 'Hallo,  <b>Welt</b>! http://x.de' ) === 'hallo welt', 'Normalisierung für Duplikate' );

/* ---------- Browser-Angabe (Prüfzahl muss zum Skript im Formular passen) ---------- */
ok( ABSPAM_Signals::parse_token( '2.5000.3.7.' . ABSPAM_Signals::token_checksum( 5000, 3, 7, SALT ), SALT ) === array( 'v' => 2, 'e' => 5000, 'k' => 3, 'p' => 7 ), 'Gültige Browser-Angabe (Version 2) wird gelesen' );
ok( ABSPAM_Signals::parse_token( '1.5000.3.0.' . ABSPAM_Signals::token_checksum( 5000, 3, 0, SALT ), SALT ) === array( 'v' => 1, 'e' => 5000, 'k' => 3, 'p' => 0 ), 'Alte Browser-Angabe (Version 1, Seite im Zwischenspeicher) wird weiter gelesen' );
ok( ABSPAM_Signals::parse_token( '2.5000.3.7.1', SALT ) === null, 'Falsche Prüfzahl wird abgelehnt' );
ok( ABSPAM_Signals::parse_token( '', SALT ) === null && ABSPAM_Signals::parse_token( 'abc', SALT ) === null, 'Leere/kaputte Angabe wird abgelehnt' );
// Dieselbe Formel wie im Skript des Formulars (JavaScript) – mit node gegenprüfen, falls vorhanden
$node = trim( (string) @shell_exec( 'command -v node' ) );
if ( $node !== '' ) {
	$js = trim( (string) shell_exec( 'node -e ' . escapeshellarg( 'var e=123456,k=17,p=88,S=' . SALT . ';console.log((e%9973+k*31+p*17+S)%65521)' ) ) );
	ok( (int) $js === ABSPAM_Signals::token_checksum( 123456, 17, 88, SALT ), 'Prüfzahl in JavaScript und PHP gleich' );
} else { echo "ÜBERSPRUNGEN Prüfzahl-Gegenprobe (node fehlt)\n"; }

/* ---------- Einzelne Signale ---------- */
$r = ABSPAM_Engine::run( human( 'Danke für den Tipp mit dem Bierfalle, hat bei uns gut funktioniert.' ), $o, $ctx );
ok( $r['decision'] === 'ham' && $r['score'] <= 10, 'Normaler Kommentar mit gültigem Token ist unauffällig (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Danke!', array( 'hp' => true ) ), $o, $ctx );
ok( $r['decision'] === 'spam', 'Ausgefülltes Honigtopf-Feld = Spam' );
$r = ABSPAM_Engine::run( human( 'Ein ganz normaler Kommentar', array( 'tok' => '' ) ), $o, $ctx );
ok( $r['decision'] === 'hold', 'Fehlende Browser-Angabe allein = verdächtig, nicht Spam (' . $r['score'] . ')' );
$e = 800; $k = 0; $p = 0; $fast = '2.' . $e . '.' . $k . '.' . $p . '.' . ABSPAM_Signals::token_checksum( $e, $k, $p, SALT );
$r = ABSPAM_Engine::run( human( 'Schöner Beitrag', array( 'tok' => $fast ) ), $o, $ctx );
ok( $r['decision'] === 'spam', 'Zu schnell und ohne Eingabe = Spam (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Das ist hilfreich', array( 'type' => 'pingback', 'api' => true ) ), $o, $ctx );
ok( $r['decision'] === 'spam', 'Pingback ist standardmäßig Spam' );
$r = ABSPAM_Engine::run( human( 'Das ist hilfreich', array( 'type' => 'pingback', 'api' => true ) ), array_merge( $o, array( 'pings' => 1 ) ), $ctx );
ok( $r['decision'] === 'ham', 'Pingback ist erlaubt, wenn eingeschaltet' );
$r = ABSPAM_Engine::run( human( 'Gute Seite http://a.xyz/1 und http://b.xyz/2 und http://bit.ly/3' ), $o, $ctx );
ok( $r['decision'] === 'spam', 'Drei Links, Kurzlink und verdächtige Endung = Spam (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Hier ein Link zu meinem Bericht: https://www.nabu.de/tiere-und-pflanzen/ein-bericht' ), $o, $ctx );
ok( $r['decision'] === 'ham', 'Ein normaler Link allein ist kein Grund (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Привет, это очень хороший сайт, спасибо большое за статью' ), $o, $ctx );
ok( $r['score'] >= 35, 'Fremde Schrift gibt Punkte' );
$r = ABSPAM_Engine::run( human( 'Привет, это очень хороший сайт, спасибо большое за статью' ), array_merge( $o, array( 'scripts_ok' => 'cyrillic' ) ), $ctx );
ok( $r['score'] < 35, 'Erlaubte Schrift gibt keine Punkte' );
$r = ABSPAM_Engine::run( human( 'Best online casino bonus, buy now, free spins' ), $o, $ctx );
ok( $r['decision'] !== 'ham', 'Werbewörter treiben die Punkte hoch (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Mein Hund muss abnehmen, hat jemand einen Tipp?' ), $o, $ctx );
ok( $r['decision'] === 'ham', 'Normales Wort „abnehmen“ ist kein Spam-Wort' );
$r = ABSPAM_Engine::run( human( 'Die Zecke lässt sich gut abnehmen mit einer Zeckenkarte.' ), $o, $ctx );
ok( $r['decision'] === 'ham', 'Zeckenkomentar mit „abnehmen“ bleibt unauffällig' );
$r = ABSPAM_Engine::run( human( 'Wir haben ein Gewinnspiel gesehen, wo gibt es das?' ), array_merge( $o, array( 'words_extra' => "gewinnspiel\n" ) ), $ctx );
ok( $r['score'] >= 20, 'Eigene Spam-Wörter zählen' );
$r = ABSPAM_Engine::run( human( 'Buy now cheap rolex' ), array_merge( $o, array( 'words_ignore' => "buy now\nrolex\n" ) ), $ctx );
ok( $r['score'] < 20, 'Ignorierte Wörter zählen nicht' );
$r = ABSPAM_Engine::run( human( 'Ein Kommentar', array( 'ua' => 'python-requests/2.31' ) ), $o, $ctx );
ok( $r['score'] >= 50, 'Bot-Kennung gibt Punkte' );
$r = ABSPAM_Engine::run( human( 'Ein Kommentar', array( 'ref_host' => 'evil.example' ) ), $o, $ctx );
ok( $r['score'] >= 20, 'Fremder Referer gibt Punkte' );
$r = ABSPAM_Engine::run( human( 'Ein Kommentar' ), $o, array_merge( $ctx, array( 'rate10' => 3 ) ) );
ok( $r['score'] >= 30, 'Viele Absendungen in 10 Minuten geben Punkte' );
$r = ABSPAM_Engine::run( human( 'Ein Kommentar' ), $o, array_merge( $ctx, array( 'ip_spam' => 6 ) ) );
ok( $r['decision'] !== 'ham' && $r['score'] >= 50, 'Besucher mit vielen früheren Spam-Treffern wird mindestens verdächtig (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Ein Kommentar' ), $o, array_merge( $ctx, array( 'dup' => 1 ) ) );
ok( $r['decision'] === 'hold', 'Gleicher Text schon gesendet = verdächtig' );
$r = ABSPAM_Engine::run( human( 'Bester Beitrag. http://spam.top/x' ), $o, array_merge( $ctx, array( 'email_ham' => 2 ) ) );
$r2 = ABSPAM_Engine::run( human( 'Bester Beitrag. http://spam.top/x' ), $o, $ctx );
ok( $r['score'] < $r2['score'], 'Schon einmal freigegebene E-Mail wird milder bewertet' );
$r = ABSPAM_Engine::run( human( 'casino viagra http://x.ru', array( 'level' => 'mod', 'hp' => true ) ), $o, $ctx );
ok( $r['decision'] === 'ham' && $r['score'] < 0, 'Moderatoren werden nie als Spam eingestuft' );
$r = ABSPAM_Engine::run( human( 'Hallo', array( 'author' => 'Best SEO Services http://x.com' ) ), $o, $ctx );
ok( $r['score'] >= 55, 'Werbename mit Adresse gibt viele Punkte (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Hallo', array( 'email' => 'x@mailinator.com' ) ), $o, $ctx );
ok( $r['score'] >= 25, 'Wegwerf-E-Mail gibt Punkte' );
$r = ABSPAM_Engine::run( human( 'Super', array( 'api' => true ) ), $o, $ctx );
ok( $r['score'] === 15, 'Über Schnittstelle: keine Browser-Prüfung, nur kleiner Aufschlag' );
$t = abspam_defaults(); $t['t_hold'] = 10; $t['t_spam'] = 20;
ok( ABSPAM_Engine::decide( 9, $t ) === 'ham' && ABSPAM_Engine::decide( 10, $t ) === 'hold' && ABSPAM_Engine::decide( 20, $t ) === 'spam', 'Schwellen greifen genau' );

/* ---------- Lernfilter ---------- */
$spam = array(
	'Buy cheap viagra online without prescription best price fast delivery',
	'Make money online from home earn 5000 dollars per week guaranteed click here',
	'Best online casino bonus free spins play now and win big jackpot',
	'We offer SEO services and backlinks to boost your website ranking visit our website',
	'Cheap replica watches rolex louis vuitton handbags outlet discount',
	'Get a payday loan fast approval no credit check apply now',
	'Hot singles in your area click here to meet tonight free registration',
	'Amazing weight loss diet pills lose 10 kilos in one week order now',
	'Crypto trading bitcoin investment guaranteed profit join our telegram group',
	'Great post thanks for sharing visit my website for cheap sunglasses',
	'Kredit ohne Schufa sofort Geld aufs Konto jetzt beantragen schnell und einfach',
	'Online Casino Bonus ohne Einzahlung jetzt spielen und gewinnen klicken Sie hier',
	'Potenzmittel günstig kaufen ohne Rezept diskrete Lieferung',
	'Geld verdienen von zu Hause schnell und einfach jetzt anmelden',
	'Backlinks kaufen günstig SEO Dienstleistung für Ihre Webseite',
	'Wir bieten Haarausfall Behandlung und Potenzmittel zum Sonderpreis jetzt bestellen',
	'Casino en línea bono gratis juega ahora y gana dinero rápido haga clic aquí',
	'Préstamos rápidos sin aval oferta limitada solicita ahora tu dinero',
	'Comprar seguidores baratos para tu cuenta resultados garantizados oferta limitada',
	'Casino en ligne bonus gratuit jouez maintenant gagner de l argent cliquez ici',
	'Crédit rapide sans justificatif offre limitée demandez maintenant',
	'Acheter des abonnés pas cher résultats garantis offre limitée',
	'Dear friend we offer digital marketing and link building services contact us today',
	'Free money no investment work from home limited offer register now',
	'Cheap loan offer apply today bad credit accepted instant approval',
	'Best keto weight loss pills order now limited offer discount code',
	'Visit our website for cheap viagra cialis and more pharmacy deals',
	'Guest post service sponsored post backlinks cheap high quality',
	'Online betting sportsbook bonus new customers free bet sign up',
	'Jetzt kaufen günstig Rabattcode Potenzmittel Casino Sportwetten Bonus',
);
$ham = array(
	'Danke für den Artikel, wir haben letzte Woche Bierfallen aufgestellt und es hat gut funktioniert',
	'Bei uns im Garten sind dieses Jahr besonders viele Nacktschnecken, hilft Schneckenkorn aus Eisenphosphat wirklich',
	'Ich habe meinen Hund nach dem Spaziergang abgesucht und eine Zecke am Ohr gefunden, wie entferne ich sie am besten',
	'Wir haben im Rasen einen Maulwurfshügel, darf man den Maulwurf umsiedeln oder ist er geschützt',
	'Vielen Dank für die ausführliche Erklärung zu den Schneckenzäunen, ich werde es im Frühjahr ausprobieren',
	'Meine Meisen nehmen das Futterhaus sehr gut an, wie oft sollte ich es reinigen',
	'Die Anzuchtglocken sind eine tolle Idee, meine Salatpflanzen sind bisher unversehrt geblieben',
	'Kann man Kaffeesatz gegen Schnecken verwenden, ich habe gelesen dass er helfen soll',
	'Wir haben ein Igelhaus im Garten und möchten wissen ob Schneckenkorn für Igel gefährlich ist',
	'Hallo, ich habe eine Frage zu den Wanderzecken, kommen die auch in Norddeutschland vor',
	'Ich bin seit kurzem in Meditation und Achtsamkeit eingestiegen, die Atemübung aus dem Beitrag hat mir geholfen',
	'Der Tipp mit dem Kupferband um die Hochbeete funktioniert bei uns erstaunlich gut',
	'Gracias por el artículo, tenemos muchas babosas en el jardín y probaremos la trampa de cerveza',
	'Hola, mi huerto está lleno de babosas después de la lluvia, qué me recomiendan para proteger las lechugas',
	'Muy buena explicación sobre las babosas negras, no sabía que también comen restos de plantas',
	'Merci pour cet article très clair, nous avons beaucoup de limaces dans le potager cette année',
	'Bonjour, est ce que les granulés au phosphate de fer sont dangereux pour les hérissons',
	'Excellent conseil pour protéger les salades avec des cloches, je vais essayer ce printemps',
	'Thank you for the detailed guide, we put out beer traps last week and caught dozens of slugs',
	'Hello, I found a tick on my dog yesterday, how long should I watch the bite area for a rash',
	'Our garden is full of slugs after the rain, does copper tape really keep them away from the raised beds',
	'Is slug pellet with iron phosphate safe for hedgehogs and birds in the garden',
	'Wir haben den Beitrag über Federn gelesen, die Eulenfeder die wir im Wald fanden ist wohl von einem Waldkauz',
	'Schöner Beitrag, ich habe den Link zum Naturschutzbund gelesen und werde die Nistkästen im Herbst reinigen',
	'Vielen Dank für die schnelle Antwort, die Zeckenkarte liegt jetzt im Verbandskasten',
	'Bei uns hat der Mulch aus Rindenstücken die Schnecken eher angelockt als abgehalten, schade',
	'Wie tief graben Maulwürfe eigentlich ihre Gänge, wir wollen eine Wiese neu ansäen',
	'Ich fand den Artikel über die Weinbergschnecke sehr interessant, die Tiere sind ja geschützt',
	'Kann ich die Schnecken einfach absammeln und im Wald aussetzen oder ist das keine gute Idee',
	'Danke, das Gewürz Mittel gegen Mücken hat meine Mutter schon immer benutzt, ich probiere es jetzt auch',
);
$spam_test = array(
	'Cheap viagra and cialis pharmacy no prescription order now',
	'Online casino bonus free spins jackpot play now click here',
	'Kredit ohne Schufa jetzt beantragen schnell Geld Casino',
	'Casino en línea gana dinero rápido oferta limitada haga clic aquí',
	'Casino en ligne gagner de l argent crédit rapide offre limitée',
	'We offer backlinks and SEO services visit our website cheap guest post',
);
$ham_test = array(
	'Danke für die Tipps, wir stellen morgen Bierfallen im Garten auf, hoffentlich helfen sie gegen die Schnecken',
	'Hallo, wir haben eine Zecke beim Hund entdeckt und möchten wissen wie lange man die Stelle beobachten sollte',
	'Muchas gracias, voy a probar el cobre alrededor de las macetas contra las babosas',
	'Merci beaucoup pour ces conseils, je vais protéger mes salades avec des cloches cette année',
	'Thanks, the slug pellets with iron phosphate worked well in our vegetable garden this summer',
	'Der Maulwurf war wieder im Rasen, wir überlegen ob wir eine Vertreibung mit Duftstoffen versuchen sollen',
);
$store = new ABSPAM_Store_Mem(); $b = new ABSPAM_Bayes( $store );
$mk = function ( $t ) { return array( 'content' => $t, 'author' => 'Test', 'email' => 'a@example.de', 'url' => '' ); };
ok( $b->classify( ABSPAM_Tokenizer::tokens( $mk( 'Hallo' ) ) )['p'] === null, 'Ohne Lernstoff gibt der Filter kein Urteil ab' );
foreach ( array_slice( $spam, 0, 3 ) as $s ) { $b->train( ABSPAM_Tokenizer::tokens( $mk( $s ) ), 'spam' ); }
foreach ( array_slice( $ham, 0, 3 ) as $s ) { $b->train( ABSPAM_Tokenizer::tokens( $mk( $s ) ), 'ham' ); }
$few = $b->classify( ABSPAM_Tokenizer::tokens( $mk( 'Cheap viagra online casino' ) ) );
ok( $few['conf'] < 0.2, 'Mit wenig Lernstoff ist das Gewicht klein (' . round( $few['conf'], 2 ) . ')' );
foreach ( $spam as $s ) { $b->train( ABSPAM_Tokenizer::tokens( $mk( $s ) ), 'spam' ); }
foreach ( $ham as $s ) { $b->train( ABSPAM_Tokenizer::tokens( $mk( $s ) ), 'ham' ); }
$hit = 0; foreach ( $spam_test as $s ) { $c = $b->classify( ABSPAM_Tokenizer::tokens( $mk( $s ) ) ); if ( $c['p'] !== null && $c['p'] > 0.8 ) { $hit++; } }
ok( $hit === count( $spam_test ), "Unbekannter Spam in 4 Sprachen wird erkannt ($hit/" . count( $spam_test ) . ')' );
$fp = 0; foreach ( $ham_test as $s ) { $c = $b->classify( ABSPAM_Tokenizer::tokens( $mk( $s ) ) ); if ( $c['p'] === null || $c['p'] > 0.5 ) { $fp++; } }
ok( $fp === 0, 'Unbekannte echte Kommentare in 4 Sprachen bleiben unter 50 % (falsch eingestuft: ' . $fp . ')' );
$conf_mid = $b->classify( ABSPAM_Tokenizer::tokens( $mk( 'Casino bonus' ) ) );
ok( $conf_mid['conf'] > 0.5 && $conf_mid['conf'] < 1, 'Mit 33 Spam- und 33 echten Kommentaren zählt der Filter zu etwa zwei Dritteln (' . round( $conf_mid['conf'], 2 ) . ')' );
$s2 = new ABSPAM_Store_Mem(); $b2 = new ABSPAM_Bayes( $s2 );
foreach ( array_merge( $spam, $spam ) as $x ) { $b2->train( ABSPAM_Tokenizer::tokens( $mk( $x ) ), 'spam' ); }
foreach ( $ham as $x ) { $b2->train( ABSPAM_Tokenizer::tokens( $mk( $x ) ), 'ham' ); }
ok( $b2->classify( ABSPAM_Tokenizer::tokens( $mk( 'Casino bonus' ) ) )['conf'] == 1, 'Ab 50 Spam- und 15 echten Kommentaren zählt der Filter voll' );
$top = $b->classify( ABSPAM_Tokenizer::tokens( $mk( 'Online casino bonus free spins' ) ) )['top'];
ok( count( $top ) > 0, 'Der Filter nennt die stärksten Merkmale' );

// Verlernen: +1 und −1 ergeben wieder den alten Stand
$before = serialize( array( $store->t, $store->ns, $store->nh ) );
$m = ABSPAM_Tokenizer::tokens( $mk( 'Ein völlig neuer Beispielsatz mit Wörtern die noch nie vorkamen xylophon quarkspeise' ) );
$b->train( $m, 'spam', 1 ); $b->train( $m, 'spam', -1 );
ok( $before === serialize( array( $store->t, $store->ns, $store->nh ) ), 'Lernen und Zurücknehmen heben sich auf' );

/* ---------- Zusammenspiel Signale + Lernfilter ---------- */
$bs = new ABSPAM_Bayes( $store );
$r  = ABSPAM_Engine::run( human( 'Cheap viagra and cialis, online casino bonus, click here' ), $o, $ctx, $bs );
ok( $r['decision'] === 'spam' && $r['bayes'] !== null && $r['bayes'] > 80, 'Spam wird mit Lernfilter sicher erkannt (' . $r['score'] . ' Punkte)' );
$r = ABSPAM_Engine::run( human( 'Danke, wir stellen morgen Bierfallen im Garten auf, hoffentlich helfen sie gegen die Schnecken' ), $o, $ctx, $bs );
ok( $r['decision'] === 'ham' && $r['score'] < 0, 'Echter Kommentar wird vom Lernfilter entlastet (' . $r['score'] . ' Punkte)' );
$r = ABSPAM_Engine::run( human( 'Danke, wir stellen morgen Bierfallen im Garten auf', array( 'tok' => '' ) ), $o, $ctx, $bs );
ok( $r['decision'] === 'hold' && strpos( $r['txt'], 'begrenzt' ) !== false, 'Ohne Browser-Angabe kann der Lernfilter höchstens 10 Punkte abziehen: Kommentar kommt in die Moderation (' . $r['score'] . ')' );
$praise = 'Toller Blogbeitrag! Die DIY-Anleitungen für den Schneckenschutz sind super hilfreich. Besonders gefällt mir die Idee mit dem Kragen – das werde ich auf jeden Fall ausprobieren. Danke für die Tipps!';
$r = ABSPAM_Engine::run( human( $praise, array( 'tok' => '', 'author' => 'super tv', 'email' => 'webmaster@super-tv.org', 'url' => 'https://supertvapk.com.co' ) ), $o, $ctx, $bs );
ok( $r['decision'] !== 'ham' && $r['score'] >= 30, 'Echter Fall von schneckenhilfe.de: Lob-Spam ohne Browser-Angabe mit Website wird trotz Lernfilter nicht mehr durchgelassen (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( $praise, array( 'author' => 'Marion' ) ), $o, $ctx, $bs );
ok( $r['decision'] === 'ham', 'Dasselbe Lob von einem echten Browser ohne Website bleibt unauffällig (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( 'Cheap viagra casino' ), array_merge( $o, array( 'bayes' => 0 ) ), $ctx, $bs );
ok( $r['bayes'] === null, 'Lernfilter lässt sich abschalten' );
ok( strpos( $r['txt'], '+' ) !== false || $r['txt'] !== '', 'Gründe werden als Text ausgegeben' );


/* ---------- 0.2.0: Verhalten, Listen, MX, Name = Webadresse ---------- */
$tokv = function ( $v, $e, $k, $p ) { return $v . '.' . $e . '.' . $k . '.' . $p . '.' . ABSPAM_Signals::token_checksum( $e, $k, $p, SALT ); };
$base = 'Danke für den Tipp mit dem Bierfalle, hat bei uns gut funktioniert.';
$r = ABSPAM_Engine::run( human( $base, array( 'tok' => $tokv( 2, 42000, 12, 0 ) ) ), $o, $ctx );
ok( $r['score'] >= 20 && strpos( $r['txt'], 'Keine Mausbewegung' ) !== false && $r['decision'] === 'ham', 'Eingabe ohne jedes Verhaltenssignal: +20, aber allein nie mehr als „unauffällig“ (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( $base, array( 'tok' => $tokv( 1, 42000, 12, 0 ) ) ), $o, $ctx );
ok( strpos( $r['txt'], 'Keine Mausbewegung' ) === false, 'Alte Seite im Zwischenspeicher (Version 1) wird nicht bestraft' );
$r = ABSPAM_Engine::run( human( $base, array( 'tok' => $tokv( 2, 42000, 12, 8 ) ) ), $o, $ctx );
ok( strpos( $r['txt'], 'Keine Mausbewegung' ) === false, 'Nur Tastatur (Bit 8) gilt als echtes Verhalten' );
$r = ABSPAM_Engine::run( human( $base, array( 'tok' => $tokv( 2, 42000, 12, 0 ) ) ), array_merge( $o, array( 'behavior' => 0 ) ), $ctx );
ok( strpos( $r['txt'], 'Keine Mausbewegung' ) === false, 'Verhaltenssignal lässt sich abschalten' );
$r = ABSPAM_Engine::run( human( $base, array( 'tok' => $tokv( 2, 900, 0, 0 ) ) ), $o, $ctx );
ok( $r['decision'] === 'spam' || $r['decision'] === 'hold', 'Bot ohne Eingabe, ohne Verhalten und zu schnell wird nicht durchgelassen (' . $r['score'] . ')' );

$bl = "203.0.113.0/24 # Netz eines Spammers\nspam@example.com\n@billig-pillen.example\nverkauf-seo.example";
$r = ABSPAM_Engine::run( human( $base, array( 'ip' => '203.0.113.77' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'spam' && strpos( $r['txt'], 'Sperrliste (203.0.113.0/24)' ) !== false, 'Sperrliste: IP-Netz trifft' );
$r = ABSPAM_Engine::run( human( $base, array( 'ip' => '203.0.114.1' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'ham', 'Sperrliste: IP außerhalb des Netzes trifft nicht' );
$r = ABSPAM_Engine::run( human( $base, array( 'email' => 'SPAM@example.com' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'spam', 'Sperrliste: E-Mail-Adresse (Groß-/Kleinschreibung egal)' );
$r = ABSPAM_Engine::run( human( $base, array( 'email' => 'x@mail.billig-pillen.example' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'spam', 'Sperrliste: @domain trifft auch Unterdomains' );
$r = ABSPAM_Engine::run( human( $base . ' Mehr unter https://www.verkauf-seo.example/angebot', array() ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'spam', 'Sperrliste: Domain im Kommentartext' );
$r = ABSPAM_Engine::run( human( $base, array( 'url' => 'http://verkauf-seo.example' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'spam', 'Sperrliste: Domain im Website-Feld' );
$r = ABSPAM_Engine::run( human( $base, array( 'email' => 'x@verkauf-seo-fan.example' ) ), array_merge( $o, array( 'block_list' => $bl ) ), $ctx );
ok( $r['decision'] === 'ham', 'Sperrliste: ähnlicher Name ist keine Übereinstimmung' );
$r = ABSPAM_Engine::run( human( $base ), array_merge( $o, array( 'block_list' => "# nur Notiz\n\n   \nkaputt@@\n" ) ), $ctx );
ok( $r['decision'] === 'ham', 'Sperrliste: Notizen, Leerzeilen und Unsinn werden ignoriert' );
$bad = human( 'Danke!', array( 'tok' => '', 'ip' => '198.51.100.9' ) );
$r1 = ABSPAM_Engine::run( $bad, $o, $ctx ); $r2 = ABSPAM_Engine::run( $bad, array_merge( $o, array( 'allow_list' => '198.51.100.9' ) ), $ctx );
ok( $r2['score'] === $r1['score'] - 60 && strpos( $r2['txt'], 'Erlaubnisliste' ) !== false, 'Erlaubnisliste nimmt genau 60 Punkte ab' );
$r = ABSPAM_Engine::run( human( 'Danke!', array( 'hp' => true, 'ip' => '198.51.100.9' ) ), array_merge( $o, array( 'allow_list' => '198.51.100.9' ) ), $ctx );
ok( $r['decision'] !== 'ham' && $r['score'] >= 30, 'Erlaubnisliste lässt ein ausgefülltes Falle-Feld trotzdem nicht als unauffällig durch (' . $r['score'] . ')' );
$r = ABSPAM_Engine::run( human( $base . ' https://www.verkauf-seo.example/', array( 'url' => 'http://verkauf-seo.example' ) ), array_merge( $o, array( 'allow_list' => 'verkauf-seo.example' ) ), $ctx );
ok( strpos( $r['txt'], 'Erlaubnisliste' ) === false, 'Erlaubnisliste gilt nur für E-Mail-Domain und IP, nicht für Links im Text oder Website-Feld' );
$r = ABSPAM_Engine::run( human( $base, array( 'ip' => '2001:db8:abcd::1' ) ), array_merge( $o, array( 'block_list' => '2001:db8::/32' ) ), $ctx );
ok( $r['decision'] === 'spam', 'Sperrliste: IPv6-Netz' );

$r = ABSPAM_Engine::run( human( $base, array( 'mx' => false ) ), $o, $ctx );
ok( strpos( $r['txt'], 'keinen Mailserver' ) !== false && $r['decision'] === 'ham', 'E-Mail-Domain ohne Mailserver: +25, allein unauffällig' );
$r = ABSPAM_Engine::run( human( $base ), $o, $ctx );
ok( strpos( $r['txt'], 'Mailserver' ) === false, 'Ohne Prüfung (mx nicht gesetzt) gibt es keine Punkte' );

ok( ABSPAM_Text::name_is_ad( 'www.billig-shop.de', 'http://billig-shop.de' ) && ABSPAM_Text::name_is_ad( 'Billig Shop', 'https://www.billig-shop.de/x' ) && ABSPAM_Text::name_is_ad( 'schnecken-profi.de', 'https://schnecken-profi.de' ), 'Name = Webadresse wird erkannt' );
ok( ! ABSPAM_Text::name_is_ad( 'Marion', 'https://www.garten-blog.de' ) && ! ABSPAM_Text::name_is_ad( 'Jo', 'https://jo-garten.de' ) && ! ABSPAM_Text::name_is_ad( 'Marion', '' ), 'Normale Namen mit fremder oder ohne Webseite bleiben unberührt' );
ok( ABSPAM_Text::name_is_address( 'www.example.de' ) && ABSPAM_Text::name_is_address( 'https://x.de' ) && ABSPAM_Text::name_is_address( 'example.de' ) && ! ABSPAM_Text::name_is_address( 'Marion S.' ) && ! ABSPAM_Text::name_is_address( 'Dr. Müller' ), 'Name sieht wie Adresse aus: richtig erkannt' );

/* ---------- Lob-Spam ohne Link ---------- */
$lob = 'Toller Beitrag! Ich fand die Tipps sehr hilfreich. Ich werde eure Empfehlungen auf jeden Fall ausprobieren, um meine Pflanzen zu schützen. Danke!';
$r = ABSPAM_Engine::run( human( $lob, array( 'author' => 'Win' ) ), $o, $ctx );
ok( $r['decision'] === 'hold' && $r['lob'], 'Lob mit Floskel und sehr kurzem Namen kommt in die Moderation, nicht in den Spam' );
ok( ABSPAM_Signals::lob( '', $lob ) === 2 && ABSPAM_Signals::lob( 'LOSTLIFE APK', $lob ) === 2, 'Leerer und werblicher Name zählen wie ein kurzer' );
$r = ABSPAM_Engine::run( human( $lob, array( 'author' => 'Marion Berger' ) ), $o, $ctx );
ok( $r['decision'] === 'ham' && ! $r['lob'], 'Gleicher Text mit normalem Namen bleibt unauffällig' );
ok( ABSPAM_Signals::lob( 'Leo', 'Vielen Dank, sehr hilfreich! Die Seite gefällt mir ausgesprochen gut und ich komme wieder.' ) === 0, 'Kurzer echter Dank ohne Floskel wird nicht erfasst' );
ok( ABSPAM_Signals::lob( 'Jo', 'Hallo, bei mir fressen die Schnecken den Salat. Ich werde den Zaun ausprobieren, aber welche Höhe braucht er?' ) === 0, 'Eigene Frage ohne Lob-Einstieg wird nicht erfasst' );

echo $fail ? "$fail FEHLER\n" : "Alles bestanden\n";
exit( $fail ? 1 : 0 );
