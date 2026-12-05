/* Tierhilfe – Hero-Video, bis 3 zufällig (inc/hero.php) */
(function(){
var h=document.querySelector('.th-hero[data-th-video]'),n=navigator.connection||{},d=h&&h.dataset;
if(!h||n.saveData||/2g/.test(n.effectiveType)||innerWidth<+d.thVideoAb||matchMedia('(prefers-reduced-motion: reduce)').matches)return;
addEventListener('load',function(){setTimeout(function(){
var v=document.createElement('video'),p=document.createElement('button'),an=0,l=(d.thVideos||'').split(' '),i=0,z,w=d.thWebm,s,
los=function(j){j?v.play().catch(function(){}):v.pause()};
if(l[1]){
i=Math.random()*l.length|0;
try{z=localStorage;if(i==z['th-hv'])i=(i+1)%l.length;z['th-hv']=i}catch(e){}
if(i)w='';
d.thVideoNr=i+1;
}
v.className='th-hero__video';
v.muted=v.loop=v.playsInline=v.autoplay=!0;
'muted playsinline aria-hidden'.split(' ').forEach(function(a){v.setAttribute(a,a>'b'?'':'true')});
[['webm',w],['mp4',l[i]||d.thVideo]].forEach(function(q){if(q[1]){s=document.createElement('source');s.type='video/'+q[0];s.src=q[1];v.append(s)}});
v.onplaying=function(){h.classList.add('ist-video')};
p.type='button';p.className='th-hero__pause';
p.onclick=function(){an=!an;los(an);p.setAttribute('aria-pressed',!an);p.setAttribute('aria-label',an?d.thPause:d.thAbspielen)};
p.onclick();h.prepend(v);h.append(p);
new IntersectionObserver(function(e){if(an)los(e[0].isIntersecting)}).observe(h);
},300)});
}());
