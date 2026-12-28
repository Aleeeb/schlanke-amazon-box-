<?php
/**
 * Kern von 1AB Spamschutz – ohne WordPress-Abhängigkeit (wird auch von tests/test-spamschutz.php geladen).
 * Enthält: Textwerkzeuge, Zerlegung in Merkmale, Lernfilter (Bayes), Einzelsignale, Gesamtbewertung.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function abspam_defaults() {
	return array(
		'mode'          => 'observe', // off | observe (nur messen und vergleichen) | active (eingreifen)
		't_hold'        => 30,        // ab dieser Punktzahl: in die Moderation
		't_spam'        => 60,        // ab dieser Punktzahl: in den Spamordner
		'min_seconds'   => 3,         // schneller abgeschickt = verdächtig
		'rate_10'       => 3,         // mehr Absendungen in 10 Minuten (je Besucher) = verdächtig
		'rate_60'       => 10,        // mehr Absendungen in 60 Minuten
		'bayes'         => 1,         // Lernfilter benutzen
		'learn_akismet' => 1,         // vom Urteil „Spam“ von Akismet lernen, solange Akismet noch läuft
		'ip_rep'        => 1,         // frühere Spam-Treffer desselben (gehashten) Besuchers/E-Mail-Absenders zählen
		'pings'         => 0,         // Pingbacks/Trackbacks annehmen
		'scripts_block' => 1,         // Kommentare in fremden Schriften (kyrillisch, chinesisch …) verdächtig
		'scripts_ok'    => '',        // erlaubte Schriften, kommagetrennt: cyrillic, greek, arabic, hebrew, cjk, thai, indic
		'words_extra'   => '',        // eigene Spam-Wörter, eines je Zeile
		'words_ignore'  => '',        // eingebaute Wörter, die nicht zählen sollen, eines je Zeile
		'delete_days'   => 15,        // Spam im Spamordner nach so vielen Tagen löschen (0 = nie)
		'log_days'      => 90,        // Protokoll so lange aufbewahren
		'ip_header'     => '',        // '' = REMOTE_ADDR; sonst HTTP_CF_CONNECTING_IP / HTTP_X_FORWARDED_FOR / HTTP_X_REAL_IP
		'purge'         => 0,         // beim Löschen des Plugins auch Tabellen und Einstellungen entfernen
		'behavior'      => 1,         // Verhalten im Formular (Maus, Touch, Scrollen, Tasten) mitbewerten – nur als Punkte, nie hart
		'mx_check'      => 0,         // E-Mail-Domain auf Mailserver prüfen (DNS-Abfrage beim Absenden), Standard aus
		'url_mode'      => 'keep',    // Website-Angabe im Kommentar: keep | werbung (entfernen, wenn Name = Webadresse) | alle (Feld ausblenden und nie speichern)
		'lob_hold'      => 1,         // Lob-Spam auch im Beobachtungsmodus in die Moderation
		'block_list'    => '',        // Sperrliste: IP/Netz, E-Mail, @domain, domain – eine je Zeile
		'allow_list'    => '',        // Erlaubnisliste: IP/Netz, E-Mail, @domain – eine je Zeile
	);
}

/* ------------------------------------------------------------------ Textwerkzeuge */
class ABSPAM_Text {
	public static function lower( $s ) { return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $s, 'UTF-8' ) : strtolower( (string) $s ); }
	public static function len( $s ) { return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $s, 'UTF-8' ) : strlen( (string) $s ); }

	/** Sieht der Name wie eine Webadresse aus (www.example.de, https://…)? */
	public static function name_is_address( $a ) {
		$a = self::lower( trim( (string) $a ) );
		if ( $a === '' ) { return false; }
		if ( preg_match( '~https?://|www\.~i', $a ) ) { return true; }
		return (bool) preg_match( '~^[\p{L}\p{N}-]+(\.[\p{L}\p{N}-]+)+$~u', $a );
	}
	/** Wirbt der Name für die angegebene Webseite (Name und Webadresse praktisch identisch)? */
	public static function name_is_ad( $author, $url ) {
		$h = self::host( $url );
		if ( $h === '' || trim( (string) $author ) === '' ) { return false; }
		if ( self::name_is_address( $author ) ) { return true; }
		$label = explode( '.', preg_replace( '~^www\.~', '', $h ) );
		$an = preg_replace( '~[^\p{L}\p{N}]+~u', '', self::lower( $author ) ); $ln = preg_replace( '~[^\p{L}\p{N}]+~u', '', self::lower( $label[0] ) );
		return self::len( $an ) >= 4 && self::len( $ln ) >= 4 && ( strpos( $ln, $an ) !== false || strpos( $an, $ln ) !== false );
	}

	public static function host( $u ) {
		$u = trim( (string) $u );
		if ( $u === '' ) { return ''; }
		if ( ! preg_match( '~^[a-z][a-z0-9+.-]*://~i', $u ) ) { $u = 'http://' . $u; }
		$h = parse_url( $u, PHP_URL_HOST );
		$h = is_string( $h ) ? strtolower( $h ) : '';
		return preg_replace( '/^www\./', '', $h );
	}
	public static function tld( $host ) {
		$p = explode( '.', (string) $host );
		return count( $p ) > 1 ? end( $p ) : '';
	}
	/** Alle Link-Ziele im Text (sichtbare Adressen, href="…", [url=…]) – als Liste von Hosts (ohne Doppelte). */
	public static function link_hosts( $t ) {
		$t = (string) $t; $urls = array();
		if ( preg_match_all( '~(?:https?://|www\.)[^\s<>"\'\]\)]+~iu', $t, $m ) ) { $urls = array_merge( $urls, $m[0] ); }
		if ( preg_match_all( '~href\s*=\s*["\']?([^"\'\s>]+)~i', $t, $m ) ) { $urls = array_merge( $urls, $m[1] ); }
		if ( preg_match_all( '~\[url=([^\]\s]+)~i', $t, $m ) ) { $urls = array_merge( $urls, $m[1] ); }
		$hosts = array();
		foreach ( $urls as $u ) { $h = self::host( $u ); if ( $h !== '' ) { $hosts[ $h ] = 1; } }
		return array_keys( $hosts );
	}
	/** Anzahl verschiedener Links (nach Adresse) */
	public static function link_count( $t ) {
		$t = (string) $t; $urls = array();
		if ( preg_match_all( '~(?:https?://|www\.)[^\s<>"\'\]\)]+~iu', $t, $m ) ) { foreach ( $m[0] as $u ) { $urls[ rtrim( strtolower( $u ), '/.,;' ) ] = 1; } }
		if ( preg_match_all( '~href\s*=\s*["\']?([^"\'\s>]+)~i', $t, $m ) ) { foreach ( $m[1] as $u ) { $urls[ rtrim( strtolower( $u ), '/.,;' ) ] = 1; } }
		if ( preg_match_all( '~\[url=([^\]\s]+)~i', $t, $m ) ) { foreach ( $m[1] as $u ) { $urls[ rtrim( strtolower( $u ), '/.,;' ) ] = 1; } }
		return count( $urls );
	}
	/** Text ohne Tags und ohne Adressen, kleingeschrieben */
	public static function plain( $t ) {
		$t = strip_tags( (string) $t );
		$t = preg_replace( '~(?:https?://|www\.)\S+~iu', ' ', $t );
		$t = preg_replace( '~\[/?url[^\]]*\]~i', ' ', $t );
		return self::lower( $t );
	}
	/** Für Duplikat-Vergleiche: nur Buchstaben/Ziffern, ein Leerzeichen */
	public static function norm( $t ) {
		$t = preg_replace( '~[^\p{L}\p{N}]+~u', ' ', self::plain( $t ) );
		return trim( (string) $t );
	}
	/** Buchstaben nach Schrift: array( 'total' => n, 'cyrillic' => n, … ) */
	public static function scripts( $s ) {
		$s = (string) $s;
		$r = array( 'total' => (int) preg_match_all( '/\p{L}/u', $s ) );
		$map = array(
			'cyrillic' => '/\p{Cyrillic}/u', 'greek' => '/\p{Greek}/u', 'arabic' => '/\p{Arabic}/u', 'hebrew' => '/\p{Hebrew}/u',
			'cjk' => '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', 'thai' => '/\p{Thai}/u', 'indic' => '/[\p{Devanagari}\p{Bengali}\p{Tamil}]/u',
		);
		foreach ( $map as $k => $re ) { $r[ $k ] = (int) preg_match_all( $re, $s ); }
		return $r;
	}
}

/* ------------------------------------------------------------------ Merkmale für den Lernfilter */
class ABSPAM_Tokenizer {
	const MAX = 500;
	/** @return array Hash(16 Zeichen) => lesbares Merkmal */
	public static function tokens( $in ) {
		$content = (string) ( isset( $in['content'] ) ? $in['content'] : '' );
		$author  = (string) ( isset( $in['author'] ) ? $in['author'] : '' );
		$email   = (string) ( isset( $in['email'] ) ? $in['email'] : '' );
		$url     = (string) ( isset( $in['url'] ) ? $in['url'] : '' );
		$tok     = array();
		foreach ( ABSPAM_Text::link_hosts( $content ) as $h ) { $tok[ 'u:' . $h ] = 1; $t = ABSPAM_Text::tld( $h ); if ( $t !== '' ) { $tok[ 't:' . $t ] = 1; } }
		$n = ABSPAM_Text::link_count( $content );
		$tok[ 'm:links' . min( $n, 5 ) ] = 1;
		$plain = ABSPAM_Text::plain( $content );
		$len   = ABSPAM_Text::len( $plain );
		if ( $len < 60 ) { $tok['m:kurz'] = 1; } elseif ( $len > 1500 ) { $tok['m:lang'] = 1; }
		$words = preg_split( '~[^\p{L}\p{N}\']+~u', $plain, -1, PREG_SPLIT_NO_EMPTY );
		$prev  = '';
		foreach ( (array) $words as $w ) {
			$l = ABSPAM_Text::len( $w );
			if ( $l < 2 || $l > 30 ) { $prev = ''; continue; }
			if ( ctype_digit( $w ) ) { $w = $l > 4 ? '#lang' : '#zahl'; }
			if ( $l >= 3 || $w[0] === '#' ) { $tok[ $w ] = 1; }
			if ( $prev !== '' ) { $tok[ 'b:' . $prev . ' ' . $w ] = 1; }
			$prev = $w;
			if ( count( $tok ) >= self::MAX ) { break; }
		}
		foreach ( (array) preg_split( '~[^\p{L}\p{N}]+~u', ABSPAM_Text::lower( $author ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) { if ( ABSPAM_Text::len( $w ) >= 3 ) { $tok[ 'a:' . $w ] = 1; } }
		if ( preg_match( '~https?://|www\.~i', $author ) ) { $tok['a:url'] = 1; }
		$uh = ABSPAM_Text::host( $url );
		if ( $uh !== '' ) { $tok[ 'w:' . $uh ] = 1; $t = ABSPAM_Text::tld( $uh ); if ( $t !== '' ) { $tok[ 'wt:' . $t ] = 1; } }
		$at = strrpos( $email, '@' );
		if ( $at !== false ) { $tok[ 'e:' . strtolower( substr( $email, $at + 1 ) ) ] = 1; }
		$out = array();
		foreach ( $tok as $k => $_ ) { $out[ substr( md5( (string) $k ), 0, 16 ) ] = (string) $k; }
		return $out;
	}
}

/* ------------------------------------------------------------------ Speicher (Test: im Arbeitsspeicher; WordPress: Datenbank, siehe wp.php) */
class ABSPAM_Store_Mem {
	public $t = array(); public $ns = 0; public $nh = 0;
	public function totals() { return array( $this->ns, $this->nh ); }
	public function get( $hs ) { $o = array(); foreach ( $hs as $h ) { if ( isset( $this->t[ $h ] ) ) { $o[ $h ] = $this->t[ $h ]; } } return $o; }
	public function add( $hs, $cls, $d ) {
		$i = $cls === 'spam' ? 0 : 1;
		foreach ( $hs as $h ) { if ( ! isset( $this->t[ $h ] ) ) { $this->t[ $h ] = array( 0, 0 ); } $this->t[ $h ][ $i ] = max( 0, $this->t[ $h ][ $i ] + $d ); if ( $this->t[ $h ][0] === 0 && $this->t[ $h ][1] === 0 ) { unset( $this->t[ $h ] ); } }
		if ( $i === 0 ) { $this->ns = max( 0, $this->ns + $d ); } else { $this->nh = max( 0, $this->nh + $d ); }
	}
}

/* ------------------------------------------------------------------ Lernfilter */
class ABSPAM_Bayes {
	private $store;
	public function __construct( $store ) { $this->store = $store; }
	public function train( $map, $cls, $delta = 1 ) { if ( $map ) { $this->store->add( array_keys( $map ), $cls, $delta ); } }
	/** @return array( 'p' => 0..1 oder null, 'conf' => 0..1, 'top' => array( Merkmal => Wahrscheinlichkeit ) ) */
	public function classify( $map ) {
		$none = array( 'p' => null, 'conf' => 0, 'top' => array() );
		list( $ns, $nh ) = $this->store->totals();
		if ( ! $map || $ns < 1 || $nh < 1 ) { return $none; }
		$rows = $this->store->get( array_keys( $map ) );
		$cand = array();
		foreach ( $rows as $h => $r ) {
			$s = (int) $r[0]; $n = (int) $r[1];
			if ( $s + $n < 2 ) { continue; } // sehr seltene Merkmale sagen nichts
			$ps = $s / $ns; $ph = $n / $nh;
			$p  = $ps / ( $ps + $ph );
			$f  = ( 0.5 + ( $s + $n ) * $p ) / ( 1 + $s + $n ); // wenig Belege = näher an 0,5
			$cand[ $h ] = min( 0.99, max( 0.01, $f ) );
		}
		if ( ! $cand ) { return $none; }
		uasort( $cand, function ( $a, $b ) { return abs( $b - 0.5 ) <=> abs( $a - 0.5 ); } );
		$cand = array_slice( $cand, 0, 25, true );
		$S = 0.0;
		foreach ( $cand as $f ) { $S += log( $f ) - log( 1 - $f ); }
		$p    = 1 / ( 1 + exp( -max( -30, min( 30, $S ) ) ) );
		$conf = min( 1, $ns / 50 ) * min( 1, $nh / 15 ); // zu wenig Lernstoff = geringes Gewicht
		$top  = array();
		foreach ( array_slice( $cand, 0, 4, true ) as $h => $f ) { $top[ isset( $map[ $h ] ) ? $map[ $h ] : $h ] = $f; }
		return array( 'p' => $p, 'conf' => $conf, 'top' => $top );
	}
}

/* ------------------------------------------------------------------ Sperr- und Erlaubnisliste */
class ABSPAM_Lists {
	/** Text (eine Angabe je Zeile, # = Kommentar) -> array( array( typ, wert, bits, roh ), … ). Typen: ip, email, maildomain, domain */
	public static function parse( $text ) {
		$out = array();
		foreach ( preg_split( '~\R~', (string) $text, -1, PREG_SPLIT_NO_EMPTY ) as $l ) {
			$parts = explode( '#', $l, 2 );
			$raw = ABSPAM_Text::lower( trim( $parts[0] ) );
			if ( $raw === '' ) { continue; }
			$ipp = explode( '/', $raw, 2 );
			if ( filter_var( $ipp[0], FILTER_VALIDATE_IP ) ) {
				$max = strpos( $ipp[0], ':' ) !== false ? 128 : 32;
				$bits = isset( $ipp[1] ) && ctype_digit( $ipp[1] ) ? min( $max, (int) $ipp[1] ) : $max;
				$out[] = array( 'ip', $ipp[0], $bits, $raw ); continue;
			}
			if ( strpos( $raw, '@' ) !== false ) {
				$raw2 = ltrim( $raw, '*' );
				if ( $raw2[0] === '@' ) { if ( strlen( $raw2 ) > 3 ) { $out[] = array( 'maildomain', substr( $raw2, 1 ), 0, $raw ); } }
				elseif ( filter_var( $raw2, FILTER_VALIDATE_EMAIL ) ) { $out[] = array( 'email', $raw2, 0, $raw ); }
				continue;
			}
			$d = ABSPAM_Text::host( $raw );
			if ( $d !== '' && strpos( $d, '.' ) !== false ) { $out[] = array( 'domain', preg_replace( '~^www\.~', '', $d ), 0, $raw ); }
			if ( count( $out ) >= 1000 ) { break; }
		}
		return $out;
	}
	public static function ip_in( $ip, $net, $bits ) {
		$a = @inet_pton( $ip ); $b = @inet_pton( $net );
		if ( $a === false || $b === false || strlen( $a ) !== strlen( $b ) ) { return false; }
		$full = intdiv( $bits, 8 ); $rest = $bits % 8;
		if ( $full > 0 && substr( $a, 0, $full ) !== substr( $b, 0, $full ) ) { return false; }
		if ( $rest > 0 ) { $m = ( 0xFF << ( 8 - $rest ) ) & 0xFF; if ( ( ord( $a[ $full ] ) & $m ) !== ( ord( $b[ $full ] ) & $m ) ) { return false; } }
		return true;
	}
	private static function dom_match( $h, $d ) { return $h !== '' && ( $h === $d || substr( $h, -strlen( $d ) - 1 ) === '.' . $d ); }
	/** @param bool $links auch Link-Ziele im Text und die Website-Angabe prüfen (nur Sperrliste) @return string Treffer (Eintrag) oder '' */
	public static function hit( $text, $in, $links ) {
		$list = self::parse( $text );
		if ( ! $list ) { return ''; }
		$email = strtolower( isset( $in['email'] ) ? (string) $in['email'] : '' ); $ip = isset( $in['ip'] ) ? (string) $in['ip'] : '';
		$ed = ( $email !== '' && strrpos( $email, '@' ) !== false ) ? substr( $email, strrpos( $email, '@' ) + 1 ) : '';
		$hosts = array();
		if ( $ed !== '' ) { $hosts[] = $ed; }
		if ( $links ) { $hosts = array_merge( $hosts, ABSPAM_Text::link_hosts( isset( $in['content'] ) ? (string) $in['content'] : '' ) ); $uh = ABSPAM_Text::host( isset( $in['url'] ) ? $in['url'] : '' ); if ( $uh !== '' ) { $hosts[] = $uh; } }
		foreach ( $list as $e ) {
			if ( $e[0] === 'ip' && $ip !== '' && self::ip_in( $ip, $e[1], $e[2] ) ) { return $e[3]; }
			if ( $e[0] === 'email' && $email === $e[1] ) { return $e[3]; }
			if ( $e[0] === 'maildomain' && self::dom_match( $ed, $e[1] ) ) { return $e[3]; }
			if ( $e[0] === 'domain' ) { foreach ( $hosts as $h ) { if ( self::dom_match( preg_replace( '~^www\.~', '', $h ), $e[1] ) ) { return $e[3]; } } }
		}
		return '';
	}
}

/* ------------------------------------------------------------------ Einzelsignale */
class ABSPAM_Signals {
	public static function words() {
		return array(
			// Englisch
			'viagra', 'cialis', 'casino', 'poker online', 'slot machine', 'online betting', 'sportsbook', 'payday loan', 'cheap loan', 'loan offer', 'crypto trading', 'bitcoin investment', 'forex', 'binary options',
			'seo service', 'seo services', 'backlinks', 'link building', 'guest post', 'sponsored post', 'buy followers', 'buy likes', 'free money', 'make money online', 'earn money online', 'work from home',
			'weight loss', 'diet pills', 'replica watches', 'rolex', 'louis vuitton', 'handbags outlet', 'essay writing', 'write my essay', 'escort', 'porn', 'xxx', 'click here', 'visit our website', 'visit my website',
			'limited offer', 'discount code', 'promo code', 'no prescription', 'canadian pharmacy', 'hair loss', 'penis enlargement', 'testosterone', 'keto', 'gambling', 'jackpot', 'free spins', 'casino bonus',
			'dear friend', 'dear sir', 'mod apk', 'apk download', 'game login', 'daman game', 'jalwa', 'okwin', 'bdg game', 'teen patti', 'colour prediction', 'satta matka', 'digital marketing', 'web design company', 'buy now', 'order now', 'viagra online',
			// Deutsch
			'kredit ohne schufa', 'schufa', 'potenzmittel', 'schnell abnehmen', 'online casino', 'glücksspiel', 'sportwetten', 'geld verdienen', 'verdiene geld', 'jetzt kaufen', 'jetzt bestellen',
			'kostenlos testen', 'rabattcode', 'gutscheincode', 'erotik', 'sexkontakte', 'kaufen sie', 'günstig kaufen', 'schnell geld', 'haarausfall', 'seo dienstleistung', 'backlinks kaufen', 'besuchen sie meine', 'klicken sie hier',
			// Spanisch
			'casino en línea', 'préstamo rápido', 'préstamos', 'comprar seguidores', 'ganar dinero', 'dinero rápido', 'pastillas', 'oferta limitada', 'haga clic aquí', 'visita mi sitio', 'apuestas', 'pérdida de peso',
			// Französisch
			'casino en ligne', 'prêt rapide', 'crédit rapide', "gagner de l'argent", 'acheter des abonnés', 'cliquez ici', 'offre limitée', 'perte de poids', 'paris sportifs', 'visitez mon site',
		);
	}
	public static function praise() {
		return array( 'great post', 'nice post', 'nice article', 'great article', 'thanks for sharing', 'thank you for sharing', 'very informative', 'good job', 'well written',
			'toller beitrag', 'toller blogbeitrag', 'toller artikel', 'schöner beitrag', 'vielen dank für die hilfreichen', 'danke für die hilfreiche', 'danke für die tipps', 'sehr hilfreich', 'wirklich hilfreich', 'super hilfreich', 'thanks for the tips', 'very helpful', 'really helpful', 'muchas gracias por', 'très utile', 'danke fürs teilen', 'danke für die informationen', 'sehr informativ', 'gut geschrieben', 'gran artículo', 'buen artículo', 'gracias por compartir', 'très bon article', 'merci pour le partage' );
	}
	/** Lob-Spam ohne Link: Antwort 0 = nein, 1 = allgemeines Lob mit Floskel, 2 = dazu leerer, sehr kurzer oder werblicher Name. */
	public static function lob( $author, $content ) {
		$t = trim( preg_replace( '~\s+~u', ' ', ABSPAM_Text::plain( $content ) ) );
		$len = ABSPAM_Text::len( $t );
		if ( $len < 60 || $len > 450 || ABSPAM_Text::link_count( $content ) > 0 ) { return 0; }
		// 1. Der Kommentar beginnt mit einem Lob oder Dank, der unter jeden Artikel passt.
		if ( ! preg_match( '~^(?:(?:ein )?(?:wirklich |sehr |super )?(?:toller|super|klasse|interessanter|informativer|hilfreicher|großartiger)(?: informativer| hilfreicher| interessanter)? (?:blog)?(?:beitrag|artikel)|(?:vielen )?(?:lieben )?dank(?:e)? für (?:den|die|diesen|diese) (?:\p{L}+ ){0,2}?(?:beitrag|artikel|tipps|infos|informationen|einblicke)|(?:great|nice|very informative|awesome) (?:post|article)|thank(?:s| you) for (?:sharing|this|the))(?![\p{L}])~u', $t ) ) { return 0; }
		// 2. Dazu eine Floskel: Versprechen, Vorfreude oder Frage in die Runde.
		if ( ! preg_match( '~werde[^.!?]{0,80}(?:ausprobieren|umsetzen|versuchen)|(?:ausprobieren|umsetzen|versuchen) werde|kann es (?:kaum )?(?:erwarten|abwarten)|freue mich (?:schon )?darauf|habt ihr[^?]{0,80}erfahrungen|(?:methoden|tipps)[^?]{0,60}(?:am besten|bei euch)[^?]{0,30}\?|gute[n]? einblicke?|danke für die inspiration|hätte nie gedacht|can\'?t wait to|i will (?:definitely )?try~u', $t ) ) { return 0; }
		$n = ABSPAM_Text::lower( trim( (string) $author ) );
		return ( ABSPAM_Text::len( $n ) <= 5 || preg_match( '~(?<![\p{L}])(?:apk|casino)(?![\p{L}])~u', $n ) ) ? 2 : 1;
	}
	public static function shorteners() { return array( 'bit.ly', 'tinyurl.com', 't.co', 'goo.gl', 'cutt.ly', 'is.gd', 'ow.ly', 'rebrand.ly', 'buff.ly', 'shorturl.at', 'tiny.cc', 'rb.gy', 't.ly', 'lnkd.in', 'soo.gd' ); }
	public static function bad_tlds() { return array( 'ru', 'su', 'top', 'xyz', 'click', 'loan', 'work', 'icu', 'cn', 'tk', 'ml', 'ga', 'cf', 'gq', 'buzz', 'rest', 'monster', 'cam', 'bid', 'win', 'vip', 'men', 'date', 'party', 'review', 'download', 'stream', 'racing', 'accountant', 'science', 'trade', 'webcam', 'cyou', 'sbs', 'quest' ); }
	public static function disposable() { return array( 'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', '10minutemail.com', 'tempmail.com', 'temp-mail.org', 'yopmail.com', 'trashmail.com', 'sharklasers.com', 'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mailnesia.com', 'mohmal.com', 'emailondeck.com', 'tempail.com', 'mintemail.com', 'spamgourmet.com' ); }

	/** Treffer aus der Wortliste (nur ganze Wörter/Wortgruppen) */
	public static function word_hits( $text, $o ) {
		$ignore = array();
		foreach ( preg_split( '~\R~', (string) ( isset( $o['words_ignore'] ) ? $o['words_ignore'] : '' ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) { $ignore[ ABSPAM_Text::lower( trim( $w ) ) ] = 1; }
		$list = array();
		foreach ( self::words() as $w ) { if ( ! isset( $ignore[ $w ] ) ) { $list[] = $w; } }
		foreach ( preg_split( '~\R~', (string) ( isset( $o['words_extra'] ) ? $o['words_extra'] : '' ), -1, PREG_SPLIT_NO_EMPTY ) as $w ) { $w = ABSPAM_Text::lower( trim( $w ) ); if ( ABSPAM_Text::len( $w ) >= 3 ) { $list[] = $w; } }
		if ( ! $list ) { return array(); }
		$re = '~(?<![\p{L}\p{N}])(?:' . implode( '|', array_map( function ( $w ) { return preg_quote( $w, '~' ); }, $list ) ) . ')(?![\p{L}\p{N}])~iu';
		$hits = array();
		if ( preg_match_all( $re, ABSPAM_Text::lower( $text ), $m ) ) { foreach ( $m[0] as $h ) { $hits[ $h ] = 1; } }
		return array_keys( $hits );
	}
	public static function token_checksum( $e, $k, $p, $salt ) { return ( ( $e % 9973 ) + $k * 31 + $p * 17 + (int) $salt ) % 65521; }
	/** Prüft die vom Browser gesetzte Angabe „<Version>.<ms>.<Eingaben>.<Verhalten>.<Prüfzahl>“ (Version 1: alte Seiten im Zwischenspeicher, Verhalten wird dann ignoriert;
	 *  Version 2: Verhalten = Summe aus 1 Zeigerbewegung, 2 Berührung, 4 Scrollen, 8 Taste, 16 Klick). null = fehlt/ungültig */
	public static function parse_token( $raw, $salt ) {
		if ( ! preg_match( '~^([12])\.(\d{1,12})\.(\d{1,3})\.(\d{1,3})\.(\d{1,6})$~', trim( (string) $raw ), $m ) ) { return null; }
		$e = (int) $m[2]; $k = (int) $m[3]; $p = (int) $m[4];
		if ( (int) $m[5] !== self::token_checksum( $e, $k, $p, $salt ) ) { return null; }
		return array( 'v' => (int) $m[1], 'e' => $e, 'k' => $k, 'p' => $p );
	}

	/**
	 * @param array $in Eingabe: author, email, url, content, type, hp (bool), tok, api (bool), level ('' | 'user' | 'mod'), ua, lang, ref_host, site_host, ip (Klartext, nur im Speicher), mx (false = Domain ohne Mailserver)
	 * @param array $o  Einstellungen
	 * @param array $c  Umfeld (aus der Datenbank): rate10, rate60, ip_spam, email_spam, email_ham, dup, salt
	 * @return array( 'points' => int, 'reasons' => array( array( Punkte, Text ), … ) )
	 */
	public static function evaluate( $in, $o, $c ) {
		$pts = 0; $why = array(); $notok = false;
		$add = function ( $p, $t ) use ( &$pts, &$why ) { if ( $p !== 0 ) { $pts += $p; $why[] = array( $p, $t ); } };
		$g = function ( $a, $k, $d = '' ) { return isset( $a[ $k ] ) ? $a[ $k ] : $d; };
		$level = $g( $in, 'level' );
		if ( $level === 'mod' ) { return array( 'points' => -100, 'reasons' => array( array( -100, 'Angemeldet als Moderator' ) ) ); }
		$author = (string) $g( $in, 'author' ); $email = strtolower( (string) $g( $in, 'email' ) ); $url = (string) $g( $in, 'url' ); $content = (string) $g( $in, 'content' );
		$type = (string) $g( $in, 'type', 'comment' ); $api = ! empty( $in['api'] );

		if ( $level === 'user' ) { $add( -20, 'Angemeldeter Benutzer' ); }

		/* Deine Listen */
		$bh = ABSPAM_Lists::hit( $g( $o, 'block_list' ), $in, true );
		if ( $bh !== '' ) { $add( 100, 'Auf deiner Sperrliste (' . $bh . ')' ); }
		else { $ah = ABSPAM_Lists::hit( $g( $o, 'allow_list' ), $in, false ); if ( $ah !== '' ) { $add( -60, 'Auf deiner Erlaubnisliste (' . $ah . ')' ); } }
		if ( $type === 'pingback' || $type === 'trackback' ) { if ( empty( $o['pings'] ) ) { $add( 70, 'Pingback/Trackback (nicht erwünscht)' ); } $api = true; }

		/* Falle und Verhalten */
		if ( ! empty( $in['hp'] ) ) { $add( 100, 'Verstecktes Feld ausgefüllt' ); }
		if ( ! $api ) {
			$t = self::parse_token( $g( $in, 'tok' ), $g( $c, 'salt', 0 ) );
			if ( $t === null ) {
				$notok = true;
				$add( 40, trim( (string) $g( $in, 'tok' ) ) === '' ? 'Browser-Angabe fehlt (kein JavaScript?)' : 'Browser-Angabe ungültig' );
			} else {
				if ( $t['e'] < (int) $g( $o, 'min_seconds', 3 ) * 1000 ) { $add( 35, 'Zu schnell abgeschickt (' . round( $t['e'] / 1000, 1 ) . ' s)' ); }
				if ( $t['k'] === 0 ) { $add( 25, 'Keine Eingabe im Formular' ); }
				if ( $t['v'] === 2 && ! empty( $o['behavior'] ) && $t['p'] === 0 ) { $add( 20, 'Keine Mausbewegung, Berührung, Scrollen oder Tastendruck' ); }
			}
		} elseif ( $type === 'comment' ) {
			$add( 15, 'Über Schnittstelle eingereicht' );
		}

		/* Anfrage */
		if ( ! $api && $type === 'comment' ) {
			$ua = (string) $g( $in, 'ua' );
			if ( trim( $ua ) === '' ) { $add( 40, 'Kein User-Agent' ); }
			elseif ( preg_match( '~(curl|python|wget|libwww|scrapy|java/|go-http|okhttp|httpclient|php/|node-fetch|axios|headless|phantom)~i', $ua ) ) { $add( 50, 'Bot-Kennung im User-Agent' ); }
			if ( trim( (string) $g( $in, 'lang' ) ) === '' ) { $add( 10, 'Keine Sprachangabe im Browser' ); }
			$rh = (string) $g( $in, 'ref_host' ); $sh = (string) $g( $in, 'site_host' );
			if ( $rh === '' ) { $add( 10, 'Kein Referer' ); } elseif ( $sh !== '' && $rh !== $sh ) { $add( 20, 'Kommt nicht von dieser Seite (' . $rh . ')' ); }
		}

		/* Links */
		$n = ABSPAM_Text::link_count( $content );
		if ( $n === 1 ) { $add( 5, '1 Link' ); } elseif ( $n === 2 ) { $add( 20, '2 Links' ); } elseif ( $n >= 3 ) { $add( 40, $n . ' Links' ); }
		if ( preg_match( '~\[url[=\]]~i', $content ) ) { $add( 40, 'BBCode-Link' ); }
		$hosts = ABSPAM_Text::link_hosts( $content );
		$uh    = ABSPAM_Text::host( $url );
		if ( $uh !== '' ) { $hosts[] = $uh; $add( 5, 'Webseite im Namensfeld' ); }
		$short = $bad = $ipl = array();
		foreach ( $hosts as $h ) {
			if ( in_array( $h, self::shorteners(), true ) ) { $short[] = $h; }
			if ( in_array( ABSPAM_Text::tld( $h ), self::bad_tlds(), true ) ) { $bad[] = $h; }
			if ( filter_var( $h, FILTER_VALIDATE_IP ) ) { $ipl[] = $h; }
		}
		if ( $short ) { $add( 25, 'Kurzlink (' . $short[0] . ')' ); }
		if ( $bad ) { $add( 15, 'Verdächtige Endung (' . $bad[0] . ')' ); }
		if ( $ipl ) { $add( 20, 'Link auf eine IP-Adresse' ); }

		/* Autor und E-Mail */
		if ( preg_match( '~https?://|www\.~i', $author ) ) { $add( 30, 'Adresse im Namen' ); }
		elseif ( count( preg_split( '~\s+~u', trim( $author ), -1, PREG_SPLIT_NO_EMPTY ) ) >= 5 ) { $add( 10, 'Sehr langer Name' ); }
		if ( $author !== '' && self::word_hits( $author, $o ) ) { $add( 25, 'Werbewort im Namen' ); }
		$ed = ( $email !== '' && strrpos( $email, '@' ) !== false ) ? substr( $email, strrpos( $email, '@' ) + 1 ) : '';
		if ( $ed !== '' && array_key_exists( 'mx', $in ) && $in['mx'] === false ) { $add( 25, 'E-Mail-Domain hat keinen Mailserver (' . $ed . ')' ); }
		if ( $ed !== '' && in_array( $ed, self::disposable(), true ) ) { $add( 25, 'Wegwerf-E-Mail (' . $ed . ')' ); }
		if ( $ed !== '' && in_array( ABSPAM_Text::tld( $ed ), self::bad_tlds(), true ) ) { $add( 10, 'E-Mail mit verdächtiger Endung' ); }

		/* Inhalt */
		$plain = ABSPAM_Text::plain( $content );
		$wh    = self::word_hits( $content, $o );
		if ( $wh ) { $add( min( 50, 20 * count( $wh ) ), 'Werbewörter: ' . implode( ', ', array_slice( $wh, 0, 4 ) ) ); }
		if ( ! empty( $o['scripts_block'] ) ) {
			$sc = ABSPAM_Text::scripts( $content );
			if ( $sc['total'] >= 10 ) {
				$ok = array_map( 'trim', explode( ',', strtolower( (string) $g( $o, 'scripts_ok' ) ) ) );
				foreach ( array( 'cyrillic', 'greek', 'arabic', 'hebrew', 'cjk', 'thai', 'indic' ) as $s ) {
					if ( $sc[ $s ] / $sc['total'] > 0.3 && ! in_array( $s, $ok, true ) ) { $add( 35, 'Fremde Schrift (' . $s . ')' ); break; }
				}
			}
		}
		$lob = ( $type === 'comment' && $level === '' ) ? self::lob( $author, $content ) : 0;
		if ( $lob ) { $add( 20, 'Allgemeines Lob ohne Bezug (Floskel)' ); }
		if ( $lob === 2 ) { $add( 15, 'Dazu Name leer, sehr kurz oder werblich' ); }
		$praise = false;
		foreach ( self::praise() as $ph ) { if ( strpos( $plain, $ph ) !== false ) { $praise = true; break; } }
		if ( $praise ) {
			if ( ( $n > 0 || $uh !== '' ) && ABSPAM_Text::len( $plain ) < 200 ) { $add( 25, 'Allgemeines Lob mit Link' ); }
			elseif ( ( $n > 0 || $uh !== '' ) && ABSPAM_Text::len( $plain ) < 400 ) { $add( 20, 'Allgemeines Lob mit Link' ); }
			elseif ( ABSPAM_Text::len( $plain ) < 80 ) { $add( 8, 'Allgemeines Lob' ); }
		}
		if ( $n > 0 && ABSPAM_Text::len( trim( $plain ) ) < 3 ) { $add( 40, 'Nur ein Link, kein Text' ); }
		$letters = (int) preg_match_all( '/\p{L}/u', $content ); $upper = (int) preg_match_all( '/\p{Lu}/u', $content );
		if ( $letters >= 20 && $upper / $letters > 0.6 ) { $add( 10, 'Fast nur Großbuchstaben' ); }
		if ( preg_match( '/[bcdfghjklmnpqrstvwxz]{10,}/i', $content ) ) { $add( 10, 'Tastaturkauderwelsch' ); }
		if ( ABSPAM_Text::len( $content ) > 4000 ) { $add( 10, 'Sehr lang' ); }
		if ( preg_match( '~[\w.+-]+@[\w-]+\.[\w.-]+~', $content ) || preg_match( '~\+?\d[\d /().-]{8,}\d~', $content ) ) { $add( 10, 'E-Mail oder Telefonnummer im Text' ); }

		/* Häufigkeit und Vorgeschichte */
		$r60 = (int) $g( $c, 'rate60', 0 ); $r10 = (int) $g( $c, 'rate10', 0 );
		if ( $r60 >= (int) $g( $o, 'rate_60', 10 ) ) { $add( 50, 'Sehr viele Absendungen in einer Stunde' ); }
		elseif ( $r10 >= (int) $g( $o, 'rate_10', 3 ) ) { $add( 30, 'Viele Absendungen in 10 Minuten' ); }
		if ( ! empty( $o['ip_rep'] ) ) {
			$s = max( (int) $g( $c, 'ip_spam', 0 ), (int) $g( $c, 'email_spam', 0 ) );
			if ( $s >= 5 ) { $add( 50, 'Früher schon ' . $s . '× Spam' ); } elseif ( $s >= 2 ) { $add( 30, 'Früher schon ' . $s . '× Spam' ); } elseif ( $s === 1 ) { $add( 10, 'Früher schon 1× Spam' ); }
			if ( (int) $g( $c, 'email_ham', 0 ) >= 1 && (int) $g( $c, 'email_spam', 0 ) === 0 && $lob !== 2 ) { $add( -30, 'E-Mail-Absender schon einmal freigegeben' ); }
		}
		$dup = (int) $g( $c, 'dup', 0 );
		if ( $dup >= 3 ) { $add( 60, 'Gleicher Text schon ' . $dup . '× gesendet' ); } elseif ( $dup >= 1 ) { $add( 40, 'Gleicher Text schon gesendet' ); }

		return array( 'points' => $pts, 'reasons' => $why, 'no_token' => $notok, 'lob' => $lob === 2 );
	}
}

/* ------------------------------------------------------------------ Gesamtbewertung */
class ABSPAM_Engine {
	public static function decide( $score, $o ) {
		if ( $score >= (int) $o['t_spam'] ) { return 'spam'; }
		if ( $score >= (int) $o['t_hold'] ) { return 'hold'; }
		return 'ham';
	}
	/** @return array( 'score', 'decision', 'bayes' (0..100 oder null), 'reasons', 'txt' ) */
	public static function run( $in, $o, $c, $bayes = null ) {
		$o = array_merge( abspam_defaults(), (array) $o );
		$r = ABSPAM_Signals::evaluate( $in, $o, $c );
		$pts = $r['points']; $why = $r['reasons']; $bp = null;
		if ( $bayes && ! empty( $o['bayes'] ) && ( isset( $in['level'] ) ? $in['level'] : '' ) !== 'mod' ) {
			$b = $bayes->classify( ABSPAM_Tokenizer::tokens( $in ) );
			if ( $b['p'] !== null && $b['conf'] > 0 ) {
				$bp = (int) round( $b['p'] * 100 );
				$x  = (int) round( ( $b['p'] - 0.5 ) * 2 * 70 * $b['conf'] ); $capped = false;
					if ( $x < -10 && ! empty( $r['no_token'] ) ) { $x = -10; $capped = true; } // ohne Browser-Angabe (kein echter Browser) zieht der Lernfilter höchstens 10 Punkte ab: Lob-Spam in guter Sprache sieht für ihn sonst echt aus
				if ( $x < 0 && ! empty( $r['lob'] ) ) { $x = 0; } // Lob-Spam: der Lernfilter darf nichts abziehen
				$tp = array();
				foreach ( $b['top'] as $w => $f ) { $tp[] = ( strlen( $w ) > 2 && $w[1] === ':' ? substr( $w, 2 ) : $w ) . ' ' . round( $f * 100 ) . '%'; }
				if ( $x !== 0 ) { $pts += $x; $why[] = array( $x, 'Lernfilter ' . $bp . ' % Spam (' . implode( ', ', array_slice( $tp, 0, 3 ) ) . ')' . ( $capped ? ', begrenzt: Browser-Angabe fehlt' : '' ) ); }
			}
		}
		$parts = array();
		foreach ( $why as $w ) { $parts[] = ( $w[0] > 0 ? '+' : '' ) . $w[0] . ' ' . $w[1]; }
		return array( 'score' => $pts, 'decision' => self::decide( $pts, $o ), 'bayes' => $bp, 'reasons' => $why, 'txt' => implode( '; ', $parts ), 'lob' => ! empty( $r['lob'] ) );
	}
}
