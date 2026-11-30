const { chromium } = require('playwright');
(async () => { const b = await chromium.launch(); const p = await b.newPage({viewport:{width:390,height:844}});
 await p.route(/^https?:\/\/(?!127\.0\.0\.1)/, r => r.abort());
 await p.goto(process.argv[2]); const H = await p.evaluate(()=>document.body.scrollHeight);
 for (let y=0;y<=H;y+=300){ await p.evaluate(y=>scrollTo(0,y),y); await p.waitForTimeout(30);} await p.waitForTimeout(300); await p.evaluate(()=>scrollTo(0,0));
 console.log(JSON.stringify(await p.evaluate(()=>[...document.images].map(i=>{const r=i.getBoundingClientRect();return {alt:i.alt,x:r.x,y:r.y+scrollY,w:r.width,h:r.height,cur:i.currentSrc.split('/').pop(),ok:i.complete&&i.naturalWidth>0}}))));
 await b.close(); })();
