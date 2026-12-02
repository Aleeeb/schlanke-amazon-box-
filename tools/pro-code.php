<?php
// Erzeugt einen Pro-Code für die 1AB-Test-Statistik (ab 0.64).
//
//   php tools/pro-code.php <Pfad zum geheimen Schlüssel> <domain.de oder *> [Ablauf JJJJ-MM-TT] [Name]
//
// Beispiele:
//   php tools/pro-code.php ~/geheim/1ab-pro-geheim.key '*' '' 'Alexander'          (eigener Code, alle Websites, ohne Ablauf)
//   php tools/pro-code.php ~/geheim/1ab-pro-geheim.key kunde.de 2027-12-31 'Kunde GmbH'
//
// Der geheime Schlüssel gehört NIE ins Repo und nie auf eine Website. Wer ihn hat, kann beliebig viele Codes erzeugen.
// Neues Schlüsselpaar (macht alle bisherigen Codes ungültig, öffentlichen Schlüssel dann in module/pro.php eintragen):
//   php -r '$k=sodium_crypto_sign_keypair(); file_put_contents("1ab-pro-geheim.key", base64_encode(sodium_crypto_sign_secretkey($k))); echo base64_encode(sodium_crypto_sign_publickey($k)), "\n";'
if ($argc < 3) { fwrite(STDERR, "Aufruf: php tools/pro-code.php <geheimer-schluessel> <domain|*> [ablauf] [name]\n"); exit(1); }
$sk = base64_decode(trim((string)@file_get_contents($argv[1])), true);
if (!$sk || strlen($sk) !== 64) { fwrite(STDERR, "Geheimer Schlüssel nicht lesbar.\n"); exit(1); }
$dom = strtolower(trim($argv[2])); $ab = trim($argv[3] ?? ''); $name = trim($argv[4] ?? '');
if ($dom !== '*' && !preg_match('/^[a-z0-9.\-]+\.[a-z]{2,}$/', $dom)) { fwrite(STDERR, "Domain bitte wie beispiel.de oder * für alle.\n"); exit(1); }
if ($ab !== '' && !preg_match('/^\d{4}-\d\d-\d\d$/', $ab)) { fwrite(STDERR, "Ablauf bitte als JJJJ-MM-TT oder leer.\n"); exit(1); }
$roh = json_encode(['d' => preg_replace('/^www\./', '', $dom), 'e' => $ab, 'n' => mb_substr($name, 0, 60), 'v' => 1], JSON_UNESCAPED_UNICODE);
$b = function ($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); };
echo '1AB-PRO-' . $b($roh) . '.' . $b(sodium_crypto_sign_detached($roh, $sk)), "\n";
