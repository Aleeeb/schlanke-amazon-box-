<?php
/**
 * Plugin Name: 1AB Ton-Vorschau
 * Description: Die Vorschau vor dem xeno-canto-Player sieht wie der Player aus. Es wird nichts von xeno-canto geladen, bis man klickt. Deaktivieren stellt die alte Vorschau her.
 * Version: 1.0.1
 * Author: Alexander (1AB)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ab1_ton_vorschau_ausgeben() {
	$daten = json_decode( (string) file_get_contents( __DIR__ . '/aufnahmen.json' ), true );
	if ( ! is_array( $daten ) ) {
		return;
	}
	?>
<style>
.abspeed-ton.ab1-tv{display:block;margin-inline:auto;background:#f3eee3;border:1px solid #d9d0bd;border-radius:6px;overflow:hidden;text-align:left}
.abspeed-ton.ab1-tv button{display:flex!important;flex-direction:column!important;align-items:stretch!important;justify-content:flex-start!important;gap:6px!important;width:100%;height:100%;padding:8px 10px;margin:0;border:0;border-radius:0;background:none;color:#222;text-align:left!important;cursor:pointer;font:13px/1.3 system-ui,sans-serif;box-shadow:none}
.ab1-tv-kopf{display:flex;justify-content:space-between;font-weight:700}
.ab1-tv-kopf b{color:#8a2f12}
.ab1-tv-sono{display:block;width:100%;height:66px;background:#fff;border:1px solid #ddd5c4}
.ab1-tv-leiste{display:flex;width:100%;align-items:center;gap:8px}
.ab1-tv-play{flex:none;display:grid;place-items:center;width:30px;height:30px;border-radius:5px;background:#8a2f12;transition:transform .2s}
.ab1-tv-play::after{content:"";margin-left:3px;border-style:solid;border-width:7px 0 7px 11px;border-color:transparent transparent transparent #fff}
.abspeed-ton.ab1-tv button:hover .ab1-tv-play{transform:scale(1.12)}
.ab1-tv-balken{flex:1;height:9px;border-radius:2px;background:#d9b9a8}
.ab1-tv-zeit{font-size:11px}
.ab1-tv-titel{display:block;font-weight:700}
.ab1-tv-titel i{font-weight:400}
.ab1-tv-klein{display:block;font-size:11px;color:#444;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
</style>
<script>
(function(){
var D=<?php echo wp_json_encode( $daten ); ?>;
function el(tag,klasse,text){var e=document.createElement(tag);e.className=klasse;if(text){e.textContent=text;}return e;}
document.querySelectorAll('.abspeed-ton[data-embed]').forEach(function(box){
var m=/xeno-canto\.org\/(\d+)\/embed/.exec(box.getAttribute('data-embed'));
if(!m||!D[m[1]]){return;}
var d=D[m[1]],knopf=box.querySelector('button');
if(!knopf){return;}
var kopf=el('span','ab1-tv-kopf'),marke=el('span','','xeno-canto ');marke.appendChild(el('b','','XC'+m[1]));kopf.appendChild(marke);
var ns='http://www.w3.org/2000/svg',sono=document.createElementNS(ns,'svg');
sono.setAttribute('class','ab1-tv-sono');sono.setAttribute('viewBox','0 0 300 66');sono.setAttribute('preserveAspectRatio','none');sono.setAttribute('aria-hidden','true');
var z=Number(m[1]);
for(var x=6;x<296;x+=4){z=(z*9301+49297)%233280;var laut=((x/28|0)%2===0)?1:0.25,h=4+(z/233280)*30*laut,r=document.createElementNS(ns,'rect');r.setAttribute('x',x);r.setAttribute('y',40-h/2-(z%7));r.setAttribute('width',2.4);r.setAttribute('height',h);r.setAttribute('fill','#333');r.setAttribute('opacity',0.25+0.6*laut);sono.appendChild(r);}
var leiste=el('span','ab1-tv-leiste');leiste.appendChild(el('span','ab1-tv-play'));leiste.appendChild(el('span','ab1-tv-balken'));leiste.appendChild(el('span','ab1-tv-zeit',d.d));
var titel=el('span','ab1-tv-titel',d.n+' ');titel.appendChild(el('i','',d.s));
var wer=el('span','ab1-tv-klein',d.r+(d.o?' · '+d.o:''));
var hinweis=el('span','ab1-tv-klein','Klick lädt den Player von xeno-canto.org');
knopf.textContent='';
[kopf,sono,leiste,titel,wer,hinweis].forEach(function(k){knopf.appendChild(k);});
knopf.setAttribute('aria-label',d.n+' anhören (Player von xeno-canto.org wird geladen)');
box.classList.add('ab1-tv');
});
}());
</script>
	<?php
}
add_action( 'wp_footer', 'ab1_ton_vorschau_ausgeben', 30 );
