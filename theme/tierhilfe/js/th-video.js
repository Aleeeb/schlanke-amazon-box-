/* Tierhilfe – Hero-Video, bis 3 zufällig (inc/hero.php); auf Wunsch ein anderes Video im Fuß (footer.php) */
(function(){
var h=document.querySelector('.th-hero[data-th-video]'),f=document.querySelector('.th-fuss[data-th-fuss-video]'),
q=h||f&&f.dataset.thVideos&&f,n=navigator.connection||{},d=q&&q.dataset;
if(!q||innerWidth<+d.thVideoAb||matchMedia('(prefers-reduced-motion: reduce)').matches)return;
addEventListener('load',function(){
/* langsame Verbindung: nur das Standbild mit Abspielknopf, geladen wird erst auf Wunsch (auch iPhone ohne Netzangabe: nach Ladezeit) */
var langsam=!!(n.saveData||/2g|3g/.test(n.effectiveType)||!n.effectiveType&&performance.now()>4000&&!window._wpCustomizeSettings),
handy=function(){try{return JSON.parse(d.thHandy)||{}}catch(e){return{}}}();
setTimeout(function(){
var l=(d.thVideos||'').split(' '),i=0,z,w=d.thWebm,nm=function(){try{return JSON.parse(d.thNamen)||{}}catch(e){return{}}}(),
film=function(ort,kl,quellen,knopfKl,box,name,jetzt){
if(langsam&&!jetzt){var k=document.createElement('button');k.type='button';k.className=knopfKl;k.setAttribute('aria-pressed','true');k.setAttribute('aria-label',d.thAbspielen);k.onclick=function(){k.remove();film(ort,kl,quellen,knopfKl,box,name,1)};ort.append(k);return}
if(innerWidth<768)quellen=quellen.map(function(q){return[q[0],handy[q[1]]||q[1]]});
var v=document.createElement('video'),p=document.createElement('button'),an=0,s,e1=box&&'thFussEinmal' in d,da=0,
los=function(j){j&&bereit&&(!e1||da&&!v.ended)?v.play().catch(function(){}):v.pause()},
zeig=function(){p.setAttribute('aria-pressed',!an);p.setAttribute('aria-label',an?d.thPause:d.thAbspielen)};
v.className=kl;
v.muted=v.playsInline=!0;v.loop=!e1;v.preload='auto';var bereit=0,frei=function(){if(bereit)return;bereit=1;if(an&&da)los(1)};v.oncanplaythrough=frei;setTimeout(frei,2500);
'muted playsinline aria-hidden'.split(' ').forEach(function(a){v.setAttribute(a,a>'b'?'':'true')});
quellen.forEach(function(q){if(q[1]){s=document.createElement('source');s.type='video/'+q[0];s.src=q[1];v.append(s)}});
v.onplaying=function(){ort.classList.add('ist-video');if(name&&!ort.querySelector('.th-video-name')){var t=document.createElement('span');t.className='th-video-name';t.textContent=name;(box||ort).append(t)}};
if(box){v.onloadeddata=v.onplaying;var hoch=function(b,hh){if(hh>b)ort.classList.add('th-fuss--hoch')};v.onloadedmetadata=function(){hoch(v.videoWidth,v.videoHeight)};/* Handy: erst das Standbild neben dem Hochkant-Video, dann das Video */if(innerWidth<768&&quellen[0]&&/-handy\.mp4$/.test(quellen[0][1])){var bild=new Image();bild.onload=function(){v.poster=bild.src;hoch(bild.naturalWidth,bild.naturalHeight);ort.classList.add('ist-video')};bild.src=quellen[0][1].replace(/\.mp4$/,'-standbild.jpg')}}
p.type='button';p.className=knopfKl;
p.onclick=function(x){an=!an;if(x&&an&&e1){da=1;v.play().catch(function(){})}else los(an);zeig()};
/* nur einmal: am Ende bleibt das letzte Bild stehen, der Knopf spielt es noch einmal ab */
v.onended=function(){an=0;zeig()};
/* Fuß-Video: nach einer Minute auf Pause (beta.151) */
if(box&&!('thFussDauer' in d))v.addEventListener('playing',function(){setTimeout(function(){an=0;v.pause();zeig()},60000)},{once:true});
if(e1){v.onpause=function(){ort.classList.add('ist-still')};v.onplay=function(){ort.classList.remove('ist-still')}}
p.onclick();(box||ort).prepend(v);ort.append(p);if(jetzt){da=bereit=1;v.play().catch(function(){})}
new IntersectionObserver(function(e){da=e[0].isIntersecting;if(an)los(da)},e1?{rootMargin:'0px 0px -20% 0px'}:{}).observe(ort);
};
if(!h)i=-1; /* Seite ohne Video-Kopf: nur der Fuß */
else{
if(l[1]){
if(d.thFest)i=0;else{i=Math.random()*l.length|0;
try{z=localStorage;if(i==z['th-hv'])i=(i+1)%l.length;z['th-hv']=i}catch(e){}}
if(i)w='';
d.thVideoNr=i+1;
}
film(h,'th-hero__video',[['webm',w],['mp4',l[i]||d.thVideo]],'th-hero__pause',0,nm[l[i]||d.thVideo]);
}
/* Fuß: eines der anderen Videos, lädt rechtzeitig vor dem Fuß und zeigt schon das erste Bild, ohne Umspringen */
var pool=f&&f.dataset.thFussVideos?f.dataset.thFussVideos.split(' '):[];
if(f&&(pool.length||l[1])){
var rest=pool.length?pool:!h&&d.thFest?[l[1]]:l.filter(function(u,k){return k!=i}),u=rest[Math.random()*rest.length|0],
b=new IntersectionObserver(function(e){if(e[0].isIntersecting){b.disconnect();
var box=document.createElement('div');box.className='th-fuss__film';f.prepend(box);
film(f,'th-fuss__video',[['mp4',u]],'th-hero__pause th-fuss__pause',box,nm[u]);
}},{rootMargin:(h?2000:600)+'px 0px'});
b.observe(f);
/* Pause-Knopf faehrt beim Scrollen durch den Fuss mit */
addEventListener('scroll',function(){var k=f.querySelector('.th-fuss__pause');if(!k)return;var r=f.getBoundingClientRect(),fest=r.top<100&&r.bottom>230;k.style.position=fest?'fixed':'';k.style.top=fest?'118px':'';k.style.zIndex=fest?'40':''},{passive:true});
}
},300)});
}());
