"""Real Windows upload engine plus an open Chrome viewer against a local mock API."""
from pathlib import Path
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from urllib.parse import urlparse,parse_qs,unquote
import base64,json,threading,subprocess,tempfile,sys,os
root=Path(__file__).resolve().parents[1]
desktop=root/"desktop/SonyUploader"
work=Path(tempfile.mkdtemp(prefix="rashmi-live-album-"))
magick=desktop/"vendor/imagemagick/magick.exe"
assert magick.exists(),"Prepare the desktop converter first."
source=work/"camera.jpg";media=work/"preview.webp"
subprocess.run([str(magick),str(root/"public/apple-touch-icon.png"),str(source)],check=True)
subprocess.run([str(magick),str(source),str(media)],check=True)
rows=[{"id":i,"albumId":21,"fileName":str(i)+".webp","fileUrl":"uploads/albums/21/"+str(i)+".webp","caption":"Photo "+str(i),"isDownload":True} for i in range(1,15)]
state={"posts":0,"publicCalls":0,"failure":False,"denied":False,"download":True,"duplicate":False}
lock=threading.Lock()
class Server(ThreadingHTTPServer):
 daemon_threads=True
 request_queue_size=256
 def handle_error(self,*args):pass
class Handler(BaseHTTPRequestHandler):
 def log_message(self,*args):pass
 def reply(self,status,value,mime="application/json"):
  data=json.dumps(value).encode() if mime=="application/json" else value
  self.send_response(status);self.send_header("Content-Type",mime);self.send_header("Content-Length",str(len(data)))
  self.send_header("Cache-Control","no-store" if mime=="application/json" else "public, max-age=31536000")
  self.end_headers()
  try:self.wfile.write(data)
  except OSError:pass
 def do_GET(self):
  url=urlparse(self.path);path=unquote(url.path);query=parse_qs(url.query)
  if path=="/__state":return self.reply(200,state)
  if path=="/__control":
   action=query["action"][0]
   if action=="add":
    with lock:
     for _ in range(int(query.get("count",["1"])[0])):
      i=rows[-1]["id"]+1;rows.append({"id":i,"albumId":21,"fileName":str(i)+".webp","fileUrl":"uploads/albums/21/"+str(i)+".webp","caption":"New photo "+str(i),"isDownload":state["download"]})
   else:state[action]=query.get("value",["1"])[0]=="1"
   return self.reply(200,state)
  if path=="/backend/api/albums/code/live/images":
   state["publicCalls"]+=1
   assert query.get("_refresh"),"Viewer data refresh must bypass stale caches."
   if state["denied"]:return self.reply(401,{"message":"Token expired"})
   assert self.headers.get("Authorization")=="Bearer viewer-test-guest"
   if state["failure"]:return self.reply(503,{"message":"Temporary interruption"})
   page=int(query.get("page",["1"])[0]);size=int(query.get("page_size",["12"])[0])
   with lock:photos=[dict(r,isDownload=state["download"]) for r in rows[(page-1)*size:page*size]]
   if state["duplicate"] and photos:photos.append(photos[0])
   return self.reply(200,{"results":{"images":photos,"pagination":{"page_number":page,"total_pages":(len(rows)+size-1)//size,"total_items":len(rows)}}})
  if path=="/backend/api/admin/profile-settings":
   assert self.headers.get("Authorization")=="Bearer viewer-test-admin"
   return self.reply(200,{"results":{"id":1,"username":"Test admin","email":"test@example.test","two_factor_enabled":False}})
  if path=="/backend/api/admin/albums/21/images":
   assert self.headers.get("Authorization")=="Bearer viewer-test-admin"
   return self.reply(200,{"results":{"data":list(rows),"pagination":{"total_pages":1}}})
  if path=="/backend/api/admin/captcha":
   return self.reply(200,{"results":{"captcha_id":"test","captcha_image":"data:image/png;base64,"+base64.b64encode((root/"public/apple-touch-icon.png").read_bytes()).decode()}})
  if path.startswith("/backend/uploads/albums/21/"):return self.reply(200,media.read_bytes(),"image/webp")
  if path.startswith("/albums/"):file=root/"out/albums/viewer-shell/index.html"
  else:
   file=(root/"out"/path.lstrip("/"))
   if file.is_dir():file=file/"index.html"
  if not file.resolve().is_relative_to((root/"out").resolve()) or not file.is_file():return self.reply(404,{})
  import mimetypes
  return self.reply(200,file.read_bytes(),mimetypes.guess_type(str(file))[0] or "application/octet-stream")
 def do_POST(self):
  assert self.path=="/backend/api/admin/albums/21/images"
  assert self.headers.get("Authorization")=="Bearer viewer-test-admin"
  data=json.loads(self.rfile.read(int(self.headers["Content-Length"])))
  assert len(data["images"])==1
  raw=base64.b64decode(data["images"][0].split(",",1)[1])
  assert raw[:2]==b"\xff\xd8"
  with lock:
   state["posts"]+=1;i=rows[-1]["id"]+1
   rows.append({"id":i,"albumId":21,"fileName":str(i)+".webp","fileUrl":"uploads/albums/21/"+str(i)+".webp","caption":"Uploaded photo "+str(i),"isDownload":state["download"]})
  return self.reply(200,{"results":{"uploaded":["http://127.0.0.1:"+str(server.server_port)+"/backend/uploads/albums/21/"+str(i)+".webp"]}})
server=Server(("127.0.0.1",0),Handler);threading.Thread(target=server.serve_forever,daemon=True).start()
exe=work/"ViewerUploadTest.exe"
compiler=Path("C:/Windows/Microsoft.NET/Framework64/v4.0.30319/csc.exe")
subprocess.run([str(compiler),"/nologo","/target:exe","/out:"+str(exe),"/r:System.Drawing.dll","/r:System.Core.dll","/r:System.Web.Extensions.dll",
 *[str(desktop/name) for name in ["Core.cs","SignIn.cs","ImagePipeline.cs","ViewerUploadTest.cs"]]],check=True)
node=root/"scripts/test-live-album.cjs"
child_env=os.environ.copy()
cached_module=Path(tempfile.gettempdir())/"studio-qa/package/index.js"
if "RASHMI_PLAYWRIGHT_MODULE" not in child_env and cached_module.exists():
 child_env["RASHMI_PLAYWRIGHT_MODULE"]=str(cached_module)
try:
 subprocess.run(["node",str(node),"http://127.0.0.1:"+str(server.server_port),str(exe),str(magick),str(source),str(work)],check=True,cwd=root,env=child_env)
finally:server.shutdown()
print("Open viewer / Windows uploader integration passed. Test output",work)
