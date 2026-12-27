#!/bin/sh
# Lokales Test-WordPress mit SQLite. Aufruf: aufsetzen.sh <WordPress-Ordner> <Ordner sqlite-database-integration>
set -e
WP="$1"; SQ="$2"; HIER="$(cd "$(dirname "$0")" && pwd)"
rm -rf "$WP/wp-content/plugins/sqlite-database-integration" "$WP/wp-content/plugins/1ab-anbindung" "$WP/wp-content/database"
mkdir -p "$WP/wp-content/plugins" "$WP/wp-content/mu-plugins"
cp -r "$SQ" "$WP/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$WP/wp-content/plugins/sqlite-database-integration#" -e 's#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#' "$SQ/db.copy" > "$WP/wp-content/db.php"
cp -r "$HIER/../1ab-anbindung" "$WP/wp-content/plugins/"
cat > "$WP/wp-config.php" <<'PHP'
<?php
define('DB_NAME','t');define('DB_USER','');define('DB_PASSWORD','');define('DB_HOST','');define('DB_CHARSET','utf8mb4');define('DB_COLLATE','');
foreach(array('AUTH_KEY','SECURE_AUTH_KEY','LOGGED_IN_KEY','NONCE_KEY','AUTH_SALT','SECURE_AUTH_SALT','LOGGED_IN_SALT','NONCE_SALT') as $k)define($k,'nur-test-'.$k);
$table_prefix='wp_';define('WP_ENVIRONMENT_TYPE','local');define('AB_ANB_TEST_OHNE_HTTPS',true);define('DISABLE_WP_CRON',true);define('WP_HTTP_BLOCK_EXTERNAL',true);define('SAVEQUERIES',true);
define('WP_DEBUG',true);define('WP_DEBUG_LOG',true);define('WP_DEBUG_DISPLAY',false);
if(!defined('ABSPATH'))define('ABSPATH',__DIR__.'/');require_once ABSPATH.'wp-settings.php';
PHP
echo '<?php add_action("shutdown",function(){global $wpdb;if(isset($_GET["zaehl"]))echo "<!--Q".count($wpdb->queries)."-->".implode("",array_map(function($f){return strpos($f,"1ab-anbindung")!==false?"<!--F".basename($f)."-->":"";},get_included_files()));},1);' > "$WP/wp-content/mu-plugins/zaehl.php"
cat > "$WP/router.php" <<'PHP'
<?php $p=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if($p!=='/'&&is_file(__DIR__.$p))return false;if(is_file(__DIR__.$p.'/index.php')&&$p!=='/'){$_SERVER['SCRIPT_NAME']=$p.'/index.php';chdir(__DIR__.$p);require __DIR__.$p.'/index.php';return;}$_SERVER['SCRIPT_NAME']='/index.php';require __DIR__.'/index.php';
PHP
cd "$WP" && php -r '
define("WP_INSTALLING",true);$_SERVER["HTTP_HOST"]="127.0.0.1:8099";require "wp-load.php";require ABSPATH."wp-admin/includes/upgrade.php";
wp_install("Testseite & Co","admin","a@example.org",true,"","test-passwort-1");update_option("siteurl","http://127.0.0.1:8099");update_option("home","http://127.0.0.1:8099");
update_option("permalink_structure","/%postname%/");wp_insert_user(array("user_login"=>"redak","user_pass"=>"test-passwort-2","role"=>"editor","user_email"=>"r@example.org"));'
php -r '$_SERVER["HTTP_HOST"]="127.0.0.1:8099";require "wp-load.php";require_once ABSPATH."wp-admin/includes/plugin.php";$r=activate_plugin("1ab-anbindung/1ab-anbindung.php");if(is_wp_error($r)){echo $r->get_error_message();exit(1);}
kses_remove_filters();$a=function($s,$t,$c,$x=array()){return wp_insert_post(array("post_type"=>$t,"post_status"=>$s,"post_title"=>"T-$s-$t","post_content"=>$c,"post_author"=>1)+$x);};
echo json_encode(array("pub"=>$a("publish","page","Hallo <style>p{}</style> Welt ä"),"priv"=>$a("private","page","GEHEIM"),"entw"=>$a("draft","post","GEHEIM"),"pw"=>$a("publish","post","GEHEIM",array("post_password"=>"x")),"lang"=>$a("publish","post",str_repeat("ä",90000))));' > "$WP/ids.json"
cat "$WP/ids.json"
