// Prüft das Skript im Kommentarformular in einem simulierten Browser (jsdom):
//   ABSPAM_DUMP_FORM=/tmp/form.json php tests/test-spamschutz-wp.php && node tests/test-spamschutz-form.js /tmp/form.json
// jsdom ist nicht Teil des Plugins; ohne jsdom wird übersprungen (NODE_PATH auf node_modules setzen).
let JSDOM; try { JSDOM = require( 'jsdom' ).JSDOM; } catch ( e ) { console.log( 'ÜBERSPRUNGEN (jsdom fehlt)' ); process.exit( 0 ); }
const d = JSON.parse( require( 'fs' ).readFileSync( process.argv[2], 'utf8' ) );
let fail = 0; const ok = ( c, m ) => { console.log( ( c ? 'OK   ' : 'FEHLER ' ) + m ); if ( ! c ) fail++; };
function run( act ) {
	const dom = new JSDOM( '<!doctype html><body><form id="f"><textarea name="comment"></textarea>' + d.html + '</form></body>', { runScripts: 'dangerously', pretendToBeVisual: true } );
	const w = dom.window, f = w.document.getElementById( 'f' ); act( w, f );
	f.dispatchEvent( new w.Event( 'submit', { bubbles: true, cancelable: true } ) );
	return { v: f.querySelector( 'input[name="abspam_j"]' ).value, w };
}
const sum = ( e, k, p ) => ( ( e % 9973 ) + k * 31 + p * 17 + d.salt ) % 65521;
const parse = v => { const m = /^2\.(\d+)\.(\d+)\.(\d+)\.(\d+)$/.exec( v ); return m ? { e: +m[1], k: +m[2], p: +m[3], c: +m[4] } : null; };
let r = run( ( w, f ) => { w.document.dispatchEvent( new w.Event( 'pointermove' ) ); w.document.dispatchEvent( new w.Event( 'keydown' ) ); f.dispatchEvent( new w.Event( 'input', { bubbles: true } ) ); f.dispatchEvent( new w.Event( 'input', { bubbles: true } ) ); } );
let t = parse( r.v );
ok( t && t.k === 2 && t.p === 1 + 8 && t.c === sum( t.e, t.k, t.p ), 'Zeigerbewegung + Taste + 2 Eingaben: Angabe "2.ms.2.9.Prüfzahl", Prüfzahl stimmt (' + r.v + ')' );
r = run( ( w ) => { for ( let i = 0; i < 5; i++ ) { w.document.dispatchEvent( new w.Event( 'scroll' ) ); w.document.dispatchEvent( new w.Event( 'touchstart' ) ); w.document.dispatchEvent( new w.Event( 'pointerdown' ) ); } } );
t = parse( r.v ); ok( t && t.k === 0 && t.p === 4 + 2 + 16 && t.c === sum( t.e, t.k, t.p ), 'Scrollen + Berührung + Klick (mehrfach) zählen je einmal (p = ' + ( t && t.p ) + ')' );
r = run( () => {} ); t = parse( r.v ); ok( t && t.k === 0 && t.p === 0 && t.c === sum( t.e, 0, 0 ), 'Ohne jede Aktion: k = 0, p = 0, Angabe trotzdem gültig' );
ok( r.w.document.querySelector( 'form' ).getAttribute( 'novalidate' ) === null, 'Skript verändert das Formular sonst nicht' );
process.exit( fail ? 1 : 0 );
