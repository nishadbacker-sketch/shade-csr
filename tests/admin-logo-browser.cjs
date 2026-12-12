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
    const info=await logo.evaluate(async e=>{await e.decode();const r=e.getBoundingClientRect();return {loaded:e.complete&&e.naturalWidth>0&&e.naturalHeight>0,width:r.width,height:r.height,visible:getComputedStyle(e).visibility==='visible',original:e.src.startsWith('data:image/webp;base64,')};});
    assert.ok(info.loaded&&info.visible&&info.original&&info.width>=68&&info.height>=68,JSON.stringify(info));
    console.log('PASS authenticated sidebar original logo at '+width+'px '+JSON.stringify(info));
   }finally{await context.close();}
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
