/* Tierhilfe – Hero-Video, bis 3 zufällig (inc/hero.php); auf Wunsch ein anderes Video im Fuß (footer.php) */
(function(){
var h=document.querySelector('.th-hero[data-th-video]'),n=navigator.connection||{},d=h&&h.dataset;
if(!h||n.saveData||/2g|3g/.test(n.effectiveType)||innerWidth<+d.thVideoAb||matchMedia('(prefers-reduced-motion: reduce)').matches)return;
addEventListener('load',function(){
if(performance.now()>2500)return; /* Seite lud langsam (auch iPhone ohne Netzangabe): kein Video */
setTimeout(function(){
var l=(d.thVideos||'').split(' '),i=0,z,w=d.thWebm,f=document.querySelector('.th-fuss[data-th-fuss-video]'),
film=function(ort,kl,quellen,knopfKl,box){
var v=document.createElement('video'),p=document.createElement('button'),an=0,s,
los=function(j){j?v.play().catch(function(){}):v.pause()};
v.className=kl;
v.muted=v.loop=v.playsInline=v.autoplay=!0;
'muted playsinline aria-hidden'.split(' ').forEach(function(a){v.setAttribute(a,a>'b'?'':'true')});
quellen.forEach(function(q){if(q[1]){s=document.createElement('source');s.type='video/'+q[0];s.src=q[1];v.append(s)}});
v.onplaying=function(){ort.classList.add('ist-video')};
if(box){v.preload='auto';v.onloadeddata=v.onplaying}
p.type='button';p.className=knopfKl;
p.onclick=function(){an=!an;los(an);p.setAttribute('aria-pressed',!an);p.setAttribute('aria-label',an?d.thPause:d.thAbspielen)};
p.onclick();(box||ort).prepend(v);ort.append(p);
new IntersectionObserver(function(e){if(an)los(e[0].isIntersecting)}).observe(ort);
};
if(l[1]){
if(d.thFest)i=0;else{i=Math.random()*l.length|0;
try{z=localStorage;if(i==z['th-hv'])i=(i+1)%l.length;z['th-hv']=i}catch(e){}}
if(i)w='';
d.thVideoNr=i+1;
}
film(h,'th-hero__video',[['webm',w],['mp4',l[i]||d.thVideo]],'th-hero__pause');
/* Fuß: eines der anderen Videos, lädt rechtzeitig vor dem Fuß und zeigt schon das erste Bild, ohne Umspringen */
if(f&&l[1]){
var rest=l.filter(function(u,k){return k!=i}),u=rest[Math.random()*rest.length|0],
b=new IntersectionObserver(function(e){if(e[0].isIntersecting){b.disconnect();
var box=document.createElement('div');box.className='th-fuss__film';f.prepend(box);
film(f,'th-fuss__video',[['mp4',u]],'th-hero__pause th-fuss__pause',box);
}},{rootMargin:'2000px 0px'});
b.observe(f);
}
},300)});
}());
