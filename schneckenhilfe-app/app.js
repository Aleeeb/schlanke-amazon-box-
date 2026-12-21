(function(){
"use strict";
var D=window.DATA, KEY="sh_merkliste_v1", app=document.getElementById("app"), nav=document.getElementById("nav");
var state={tab:"start",step:0,sym:null,place:null,amount:null,filter:"saison"};
function load(){try{return JSON.parse(localStorage.getItem(KEY))||{tips:[],results:[]}}catch(e){return{tips:[],results:[]}}}
function save(m){try{localStorage.setItem(KEY,JSON.stringify(m))}catch(e){}}
function h(tag,attrs){var e=document.createElement(tag);attrs=attrs||{};for(var k in attrs){if(k==="text")e.textContent=attrs[k];else if(k==="on")for(var ev in attrs.on)e.addEventListener(ev,attrs.on[ev]);else e.setAttribute(k,attrs[k])}(function add(list){for(var i=0;i<list.length;i++){var c=list[i];if(c==null)continue;if(Array.isArray(c)){add(c);continue}e.appendChild(typeof c==="string"?document.createTextNode(c):c)}})([].slice.call(arguments,2));return e}
function by(list,id){return list.filter(function(x){return x.id===id})[0]}
function clear(){while(app.firstChild)app.removeChild(app.firstChild);window.scrollTo(0,0)}
function inSeason(t){return t.months==="alle"||t.months.indexOf(new Date().getMonth()+1)>-1}
function tipOfDay(){var d=new Date(),n=Math.floor((d-new Date(d.getFullYear(),0,0))/864e5),l=D.tips.filter(inSeason);return l[n%l.length]}
function toggle(kind,id){var m=load(),i=m[kind].indexOf(id);if(i>-1)m[kind].splice(i,1);else m[kind].push(id);save(m);return i===-1}
function has(kind,id){return load()[kind].indexOf(id)>-1}

function heart(kind,id,after){var b=h("button",{"class":"heart","aria-label":"Merken"});function set(){var on=has(kind,id);b.textContent=on?"❤️":"🤍";b.setAttribute("aria-pressed",on)}b.addEventListener("click",function(){toggle(kind,id);set();if(after)after()});set();return b}
function tipCard(t,after){return h("div",{"class":"card"},h("div",{"class":"tiphead"},h("h3",{text:t.title}),heart("tips",t.id,after)),h("p",{text:t.text}),h("span",{"class":"tag",text:t.months==="alle"?"Ganzjährig":"Jetzt passend: "+(inSeason(t)?"ja":"andere Saison")}))}

function progress(n){var p=h("div",{"class":"prog"});for(var i=0;i<3;i++)p.appendChild(h("i",{"class":i<n?"on":""}));return p}
function optBtn(o,fn){return h("button",{"class":"opt",on:{click:fn}},h("span",{"class":"ic",text:o.icon}),h("span",null,h("b",{text:o.label}),o.sub?h("small",{text:o.sub}):null))}

function viewStart(){clear();
 var t=tipOfDay();
 if(state.step===0){
  app.appendChild(h("div",{"class":"card hero"},h("span",{"class":"lbl",text:"Tipp des Tages"}),h("h3",{text:t.title,style:"margin:4px 0"}),h("p",{text:t.text,style:"margin:0"})));
  app.appendChild(h("h2",{text:"Wo ist Dein Problem?"}));app.appendChild(progress(1));
  D.symptoms.forEach(function(s){app.appendChild(optBtn(s,function(){state.sym=s.id;state.step=1;viewStart()}))});
 }else if(state.step===1){
  app.appendChild(h("h2",{text:"Wo passiert es?"}));app.appendChild(progress(2));
  D.places.forEach(function(s){app.appendChild(optBtn(s,function(){state.place=s.id;state.step=2;viewStart()}))});
  app.appendChild(back());
 }else if(state.step===2){
  app.appendChild(h("h2",{text:"Wie stark ist es?"}));app.appendChild(progress(3));
  D.amounts.forEach(function(s){app.appendChild(optBtn(s,function(){state.amount=s.id;state.step=3;viewStart()}))});
  app.appendChild(back());
 }else{viewResult()}
}
function back(){return h("div",{"class":"row"},h("button",{"class":"btn alt",on:{click:function(){state.step--;viewStart()}}},"← Zurück"))}
function steps(label,cls,arr){return h("div",{"class":"step "+cls},h("span",{"class":"lbl",text:label}),h("ul",null,arr.map(function(x){return h("li",{text:x})})))}
function viewResult(){
 var r=D.results[state.sym],a=r[state.amount],rid=state.sym+"|"+state.place+"|"+state.amount;
 app.appendChild(progress(3));
 app.appendChild(h("h2",{text:r.title}));
 app.appendChild(h("div",{"class":"card"},h("p",{text:r.diag,style:"margin:0"})));
 app.appendChild(h("div",{"class":"card"},steps("1 · Heute","s1",a.now),steps("2 · Diese Woche","s2",a.week),steps("3 · Vorbeugen","s3",a.prev)));
 app.appendChild(h("div",{"class":"card hero"},h("span",{"class":"lbl",text:"Dein Ort"}),h("p",{text:D.placeTips[state.place],style:"margin:4px 0 0"})));
 var save_=h("button",{"class":"btn"});function s(){save_.textContent=has("results",rid)?"❤️ Gemerkt (entfernen)":"🤍 Plan merken"}
 save_.addEventListener("click",function(){toggle("results",rid);s()});s();
 app.appendChild(h("div",{"class":"row"},save_,h("button",{"class":"btn alt",on:{click:function(){state={tab:"start",step:0,filter:state.filter};viewStart()}}},"Neu starten")));
}
function planCard(rid,after){var p=rid.split("|"),r=D.results[p[0]],a=r[p[2]],pl=by(D.places,p[1]);
 return h("div",{"class":"card"},h("div",{"class":"tiphead"},h("h3",{text:r.title}),heart("results",rid,after)),h("span",{"class":"tag",text:pl.label+" · "+by(D.amounts,p[2]).label}),steps("Heute","s1",a.now),steps("Diese Woche","s2",a.week),steps("Vorbeugen","s3",a.prev))}

function viewTips(){clear();
 app.appendChild(h("h2",{text:"Tipps"}));
 var row=h("div",{"class":"row",style:"margin:0 0 14px"});
 [["saison","Jetzt passend"],["alle","Alle"]].forEach(function(f){row.appendChild(h("button",{"class":"btn "+(state.filter===f[0]?"":"alt"),on:{click:function(){state.filter=f[0];viewTips()}}},f[1]))});
 app.appendChild(row);
 D.tips.filter(function(t){return state.filter==="alle"||inSeason(t)}).forEach(function(t){app.appendChild(tipCard(t))});
}
function viewList(){clear();
 var m=load();app.appendChild(h("h2",{text:"Meine Merkliste"}));
 if(!m.tips.length&&!m.results.length){app.appendChild(h("div",{"class":"empty"},h("div",{text:"🤍",style:"font-size:48px"}),h("p",{text:"Noch nichts gemerkt. Tippe bei einem Tipp oder Plan auf das Herz."})));return}
 m.results.forEach(function(r){app.appendChild(planCard(r,viewList))});
 m.tips.forEach(function(id){var t=by(D.tips,id);if(t)app.appendChild(tipCard(t,viewList))});
}
function viewInfo(){clear();
 app.appendChild(h("h2",{text:D.info.title}));
 app.appendChild(h("div",{"class":"card"},h("p",{text:D.info.text}),h("p",{text:D.info.privacy})));
 app.appendChild(h("div",{"class":"card"},h("p",{id:"status",text:"Offline-Modus: wird geprüft …",style:"margin:0"})));
 app.appendChild(h("div",{"class":"row"},h("button",{"class":"btn danger",on:{click:function(){if(confirm("Merkliste wirklich löschen?")){save({tips:[],results:[]});viewInfo()}}}},"Merkliste löschen")));
 var s=document.getElementById("status");
 if("serviceWorker" in navigator&&navigator.serviceWorker.controller)s.textContent="✅ Bereit: Die App funktioniert auch ohne Internet.";
 else s.textContent="Beim ersten Öffnen lädt die App sich für offline. Danach geht sie ohne Internet.";
}
var views={start:viewStart,tips:viewTips,list:viewList,info:viewInfo};
function go(tab){state.tab=tab;[].forEach.call(nav.querySelectorAll("button"),function(b){if(b.dataset.tab===tab)b.setAttribute("aria-current","page");else b.removeAttribute("aria-current")});views[tab]()}
[].forEach.call(nav.querySelectorAll("button"),function(b){b.addEventListener("click",function(){if(b.dataset.tab==="start"&&state.tab==="start"){state.step=0}go(b.dataset.tab)})});
var off=document.getElementById("offline");
function net(){off.style.display=navigator.onLine?"none":"block"}
window.addEventListener("online",net);window.addEventListener("offline",net);net();
go("start");
if("serviceWorker" in navigator)window.addEventListener("load",function(){navigator.serviceWorker.register("sw.js").catch(function(){})});
})();
