// Isolated UI fixture server. No requests are forwarded to staging/production.
// All records below are explicit examples, never production data or login credentials.
const http=require('http'),fs=require('fs'),path=require('path');
const port=Number(process.env.BUSINESS_PREVIEW_PORT||3027),root=path.resolve('out');
let clientRows=[{id:1,version:1,name:'Example client',email:'example@example.test',phone:'',address:'Example address'}];
const event={id:1,version:1,client_id:1,name:'Example event',start_date:'2027-02-01',venue:'Example venue',services:['Photography','Event coverage'],deliverables:['Edited digital gallery'],terms:'Example agreed terms',agreed_amount:'1000.10',agreed_paise:100010,schedule:[],sessions:[],album_ids:[]};
const eventRows=[event];
const business={name:'Rashmi Photography',tagline:'Capturing Happiness...',website:'www.rashmiphotography.com',phone:'+91 97059 97571',address:'Badangpet, Hyderabad',terms:'',payment_details:'',payment_verified:false,numbering_verified:false,tax_mode:'unconfigured',invoice_type:'unconfigured',logo_id:null,prefixes:{quote:'EXAMPLE-Q',invoice:'EXAMPLE-I',receipt:'EXAMPLE-R'}};
const caps=Object.fromEntries(['clients','events','documents','quotes','finance','payments','issue','settings'].map(k=>[k,{read:true,create:true,update:true}]));
const snapshot={schema:1,kind:'quote',number:'EXAMPLE-Q-000001',issued_at:'2027-01-01 10:00:00',settings_version:1,business,client:clientRows[0],event,sessions:[],package:{services:event.services,deliverables:event.deliverables,terms:event.terms,schedule:[]},total_paise:100010,balance_at_issue_paise:100010};
const doc={id:1,kind:'quote',event_id:1,version:2,status:'issued',number:snapshot.number,amount:'1000.10',total_paise:100010,snapshot,draft:snapshot.package,history:[{action:'issued',created_at:'2027-01-01 10:00:00'}],logo_data:null};
const docRows=[doc];
const workspace=()=>({page:1,page_size:25,collections:{clients:{rows:clientRows,total:clientRows.length,pages:1},events:{rows:eventRows,total:eventRows.length,pages:1},documents:{rows:docRows,total:docRows.length,pages:1},payments:{rows:[{id:1,event_id:1,amount:'300.00',unallocated:'300.00',purpose:'advance',reference:'Example payment'}],total:1,pages:1}}});
const server=http.createServer(async(req,res)=>{
 const url=new URL(req.url,'http://127.0.0.1:'+port);const p=url.pathname;
 if(p.includes('/api/')){
  res.setHeader('Content-Type','application/json');res.setHeader('Cache-Control','no-store');let result=[];
  if(p.endsWith('/profile-settings'))result={id:1,username:'Fixture Owner',email:'owner@example.test',two_factor_enabled:false};
  else if(p.endsWith('/capabilities'))result=caps;
  else if(p.endsWith('/workspace'))result=workspace();
  else if(req.method==='GET'&&p.endsWith('/settings'))result={version:1,business,next_numbers:{quote:1,invoice:1,receipt:1},logo_data:null};
  else if(req.method==='GET'&&/\/documents\/\d+$/.test(p))result=docRows.find(row=>row.id===Number(p.split('/').pop()));
  else if(p.endsWith('/events/1/balance'))result={received:'300.00',balance_due:'700.10',unallocated:'300.00',credit:'0.00'};
  else if(req.method==='POST'&&p.endsWith('/clients')){
   let raw='';for await(const chunk of req)raw+=chunk;if(raw.length>100000){res.statusCode=413;res.end('{}');return}
   const body=JSON.parse(raw);const row={...body,id:clientRows.length+1,version:1};clientRows.push(row);result={id:row.id,version:1};
  }else if(req.method==='POST'&&p.endsWith('/events')){
   let raw='';for await(const chunk of req)raw+=chunk;
   const body=JSON.parse(raw),row={...body,id:eventRows.length+1,version:1,sessions:[],album_ids:[]};eventRows.push(row);result={id:row.id,version:1};
  }else if(req.method==='POST'&&p.endsWith('/quotes')){
   let raw='';for await(const chunk of req)raw+=chunk;
   const body=JSON.parse(raw),selectedEvent=eventRows.find(row=>row.id===body.event_id);
   const row={id:docRows.length+1,kind:'quote',event_id:body.event_id,version:1,status:'draft',number:null,total_paise:Math.round(Number(body.amount)*100),amount:body.amount,draft:{services:body.services,deliverables:body.deliverables,terms:body.terms,schedule:[]},history:[],logo_data:null};
   row.snapshot={...snapshot,event:selectedEvent,package:row.draft,number:'Draft',issued_at:null,total_paise:row.total_paise};docRows.push(row);result={id:row.id,version:1};
  }else if(req.method!=='GET'){res.statusCode=503;res.end(JSON.stringify({message:'This example server supports layout review and client/event/quote component tests only.'}));return}
  res.end(JSON.stringify({results:result,message:'Local example fixture',error_code:200}));return;
 }
 if(p.split('/').some(x=>x.startsWith('.'))){res.statusCode=404;res.end();return}
 let file=path.resolve(root,'.'+decodeURIComponent(p));if(!file.startsWith(root+path.sep)){res.statusCode=404;res.end();return}
 if(fs.existsSync(file)&&fs.statSync(file).isDirectory())file=path.join(file,'index.html');
 if(!fs.existsSync(file)){res.statusCode=404;res.end();return}
 const ext=path.extname(file);let data=fs.readFileSync(file);
 if(ext==='.js')data=Buffer.from(data.toString().replace(/http:\/\/127\.0\.0\.1:[0-9]+\/backend/g,'http://127.0.0.1:'+port+'/backend'));
 if(ext==='.html'&&p.startsWith('/admin/')){
  let bootstrap='<script>localStorage.setItem("adminToken","fixture-only-not-a-live-session");localStorage.setItem("adminExpiresAt",String(Date.now()+3600000));localStorage.setItem("roleId","7");localStorage.setItem("menu","[]");localStorage.setItem("rashmi-cookie-notice-v1","acknowledged");</script>';
  if(url.searchParams.get('preview')==='services')bootstrap+='<script>let stage=0;const observer=new MutationObserver(()=>{if(stage===0){const button=[...document.querySelectorAll("button")].find(el=>el.textContent==="Add event");if(button){stage=1;button.click()}}else{const details=document.querySelector(".business-service-dropdown");if(details){details.open=true;observer.disconnect()}}});observer.observe(document,{childList:true,subtree:true});</script>';
  data=Buffer.from(data.toString().replace('<head>','<head>'+bootstrap));
 }
 res.setHeader('Content-Type',({'.html':'text/html','.txt':'text/plain','.js':'text/javascript','.css':'text/css','.woff2':'font/woff2','.svg':'image/svg+xml','.png':'image/png','.webp':'image/webp','.ico':'image/x-icon','.json':'application/json'})[ext]||'application/octet-stream');res.end(data);
});server.listen(port,'127.0.0.1',()=>console.log('Isolated business UI fixtures: http://127.0.0.1:'+port+'/admin/business/'));
