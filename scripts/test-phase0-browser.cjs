// Run against a fresh offline test export. All API traffic is intercepted.
const {chromium}=require(process.env.RASHMI_PLAYWRIGHT_MODULE || 'playwright-core');
const fs=require('fs'),path=require('path'),assert=require('assert');
(async()=>{const browser=await chromium.launch({executablePath:process.env.RASHMI_CHROME || 'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe'});try{
 for(const width of [390,1440]){
  const context=await browser.newContext({viewport:{width,height:900}});await context.addInitScript(()=>localStorage.setItem('rashmi-cookie-notice-v1','acknowledged'));
  const page=await context.newPage();let logins=0,logoutFailed=true,revoked=false;const errors=[];page.on('pageerror',e=>errors.push(e.message));
  const challenge='chl_'+ 'a'.repeat(64),token='stf_'+ 'b'.repeat(64);
  await page.route('**/*',async route=>{
   const url=new URL(route.request().url());
   if(url.pathname.includes('/api/')){
    if(url.pathname.endsWith('/admin/captcha'))return route.fulfill({json:{results:{captcha_id:'fixture',captcha_image:'data:image/svg+xml;base64,'+Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" width="150" height="60"><text x="10" y="30">ABCDE</text></svg>').toString('base64')}}});
    if(url.pathname.endsWith('/admin/login')){const body=route.request().postDataJSON();logins++;if(logins===1){assert(body.username&&body.password&&body.captcha_id);return route.fulfill({json:{results:{requires_2fa:true,admin_id:9,login_challenge:challenge}}})}assert.equal(body.login_challenge,challenge);assert.equal(body['2fa_code'],'123456');return route.fulfill({json:{results:{token,expires_in:1800,admin:{id:9,username:'Fixture',role_id:7},menu:[]}}})}
    if(url.pathname.endsWith('/admin/logout')){assert.equal(route.request().headers().authorization,'Bearer '+token);if(logoutFailed)return route.fulfill({status:503,json:{message:'Fixture connection failure'}});revoked=true;return route.fulfill({json:{results:null}})}
    if(url.pathname.endsWith('/profile-settings'))return route.fulfill({json:{results:{id:9,username:'Fixture',email:'fixture@example.test',two_factor_enabled:true}}});
    if(url.pathname.endsWith('/analytics'))return route.fulfill({json:{results:{total_users:1,active_users:1,total_roles:1,total_albums:0,total_enquiries:0,locked_albums:0}}});
    return route.fulfill({json:{results:[]}});
   }
   if(url.origin!=='http://phase0.local')return route.abort();
   let file=path.join(process.cwd(),'out',decodeURIComponent(url.pathname));if(fs.existsSync(file)&&fs.statSync(file).isDirectory())file=path.join(file,'index.html');
   if(!fs.existsSync(file))return route.fulfill({status:404,body:''});
   return route.fulfill({contentType:({'.html':'text/html','.txt':'text/plain','.js':'text/javascript','.css':'text/css','.svg':'image/svg+xml','.webp':'image/webp','.woff2':'font/woff2','.json':'application/json'})[path.extname(file)]||'application/octet-stream',body:fs.readFileSync(file)});
  });
  await page.goto('http://phase0.local/login/');await page.getByLabel('Username',{exact:true}).fill('Fixture');await page.getByLabel('Password',{exact:true}).fill('fixture-password-only');await page.getByLabel('CAPTCHA',{exact:true}).fill('ABCDE');await page.getByRole('button',{name:'Login',exact:true}).click();await page.getByLabel('2FA Code',{exact:true}).fill('123456');await page.getByRole('button',{name:'Verify 2FA',exact:true}).click();await page.waitForURL('**/admin/');await page.getByRole('button',{name:'Account menu'}).waitFor();
  const remaining=await page.evaluate(()=>Number(localStorage.getItem('adminExpiresAt'))-Date.now());assert(remaining>1700000&&remaining<=1800000);assert(!await page.evaluate(()=>document.cookie.includes('adminToken=')));
  await page.getByRole('button',{name:'Account menu'}).click();await page.getByRole('button',{name:'Logout',exact:true}).click();await page.getByRole('alert').filter({hasText:'Could not revoke'}).waitFor();assert(await page.evaluate(()=>!!localStorage.getItem('adminToken')));logoutFailed=false;await page.getByRole('button',{name:'Retry Sign out',exact:true}).click();await page.waitForURL('**/login/');assert(revoked);assert.equal(await page.evaluate(()=>localStorage.getItem('adminToken')),null);assert.deepEqual(errors,[]);
  console.log('PASS '+width+'px: CAPTCHA, bound 2FA request, server expiry, no token cookie, failed revocation notice and successful server logout');await context.close();
 }
}finally{await browser.close()}})().catch(e=>{console.error(e.message);process.exitCode=1});
