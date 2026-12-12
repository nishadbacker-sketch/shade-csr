const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const origin=process.env.SHADE_LOCAL_URL;assert.ok(/^http:\/\/127\.0\.0\.1:\d+$/.test(origin));
 const cookie=process.env.SHADE_LOCAL_COOKIE;assert.ok(cookie&&cookie.startsWith('SHADE_LEDGER='));
 const browser=await chromium.launch({headless:true});
 try{
  for(const width of [375,768,1440]){
   const context=await browser.newContext({viewport:{width,height:900}});
   try{
    await context.addCookies([{name:'SHADE_LEDGER',value:cookie.slice(cookie.indexOf('=')+1),url:origin,secure:true,httpOnly:true,sameSite:'Strict'}]);
    const page=await context.newPage();
    await page.goto(origin+'/donations.php?admin=1&view=dashboard',{waitUntil:'domcontentloaded'});
    const logo=page.locator('#admin-sidebar-logo');await logo.waitFor({state:'visible',timeout:10000});
    const info=await logo.evaluate(async e=>{await e.decode();const r=e.getBoundingClientRect();return {loaded:e.complete&&e.naturalWidth>0&&e.naturalHeight>0,width:r.width,height:r.height,naturalWidth:e.naturalWidth,naturalHeight:e.naturalHeight,visible:getComputedStyle(e).visibility==='visible',original:e.src.startsWith('data:image/webp;base64,')};});
    assert.ok(info.loaded&&info.visible&&info.original&&info.width>=180&&info.height>=75&&info.naturalWidth===560&&info.naturalHeight===239&&info.width/info.height>2.2&&info.width/info.height<2.5,JSON.stringify(info));
    const icons=page.locator('#admin-main-nav a .admin-menu-icon');
    assert.equal(await icons.count(),7);
    const iconInfo=await icons.evaluateAll(els=>els.map(e=>{const r=e.getBoundingClientRect();return {width:r.width,height:r.height,visible:getComputedStyle(e).display!=='none'&&getComputedStyle(e).visibility==='visible',label:e.parentElement.innerText.trim(),drawn:e.children.length>0};}));
    assert.ok(iconInfo.every(e=>e.visible&&e.drawn&&e.label.length>0&&e.width>=19&&e.height>=19),JSON.stringify(iconInfo));
    console.log('PASS authenticated sidebar original logo and seven navigation icons at '+width+'px '+JSON.stringify(iconInfo.map(e=>e.label)));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
