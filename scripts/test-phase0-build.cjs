// Offline build verification only. Never deploy this fixture output.
const http=require('http'),{spawn}=require('child_process'),fs=require('fs'),path=require('path');
const requests=[];
const server=http.createServer((req,res)=>{requests.push(req.url);res.setHeader('Content-Type','application/json');res.end(JSON.stringify(req.url.includes('homepage-images')?{results:{sections:{hero:[]}}}:{results:[],data:[],albums:[]}))});
server.listen(0,'127.0.0.1',()=>{const base='http://127.0.0.1:'+server.address().port+'/backend';const log=fs.openSync(path.join(process.env.TEMP,'phase0-offline-build.log'),'w');const child=spawn('cmd.exe',['/d','/c','npm.cmd run build'],{cwd:process.cwd(),env:{...process.env,NEXT_PUBLIC_API_BASE_URL:base},stdio:['ignore',log,log]});child.on('exit',code=>{fs.closeSync(log);console.log('Offline build exit:',code,'; local fixture API requests:',requests.length);server.close();process.exitCode=code||0})});
