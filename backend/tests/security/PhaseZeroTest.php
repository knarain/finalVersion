<?php
use CodeIgniter\Test\{CIUnitTestCase,FeatureTestTrait};
use Config\Database;
use App\Libraries\{StaffSessions,StaffAccess,StaffBaseline};
use PHPUnit\Framework\Attributes\DataProvider;
final class PhaseZeroTest extends CIUnitTestCase
{
 use FeatureTestTrait;
 private string $owner;private string $viewer;private string $hash;
 protected function setUp(): void
 {
  parent::setUp();config('StaffSecurity')->sessionKey=str_repeat('offline-fixture-',4);config('StaffSecurity')->siteURL='https://studio.example';config('Database')->tests=array_replace(config('Database')->tests,['database'=>':memory:','DBDriver'=>'SQLite3','DBPrefix'=>'','DBDebug'=>true]);
  $this->db=Database::connect('tests',false);$this->assertSame('SQLite3',$this->db->DBDriver);$this->assertSame(':memory:',$this->db->database);
  foreach ([
   'roles'=>'id INTEGER PRIMARY KEY, name TEXT, description TEXT, is_active INTEGER',
   'admins'=>'id INTEGER PRIMARY KEY, role_id INTEGER, username TEXT UNIQUE, email TEXT, password_hash TEXT, watch_word TEXT, is_active INTEGER, two_factor_enabled INTEGER, created_at TEXT, updated_at TEXT',
   'modules'=>'id INTEGER PRIMARY KEY, name TEXT, slug TEXT, parent_id INTEGER, is_sub_module INTEGER, icon TEXT, url TEXT, "order" INTEGER',
   'permissions'=>'id INTEGER PRIMARY KEY, name TEXT, slug TEXT',
   'role_module_permissions'=>'id INTEGER PRIMARY KEY, role_id INTEGER, module_id INTEGER, permission_id INTEGER',
   'albums'=>'id INTEGER PRIMARY KEY, client_names TEXT, event_date TEXT, category_id INTEGER, is_locked INTEGER, is_active INTEGER, album_code TEXT, is_download INTEGER, cover_image TEXT, created_at TEXT, updated_at TEXT',
   'album_images'=>'id INTEGER PRIMARY KEY, album_id INTEGER, filename TEXT, file_url TEXT, caption TEXT, created_at TEXT',
   'album_access'=>'id INTEGER PRIMARY KEY, album_id INTEGER, email TEXT, password_hash TEXT, is_active INTEGER',
   'album_comments'=>'id INTEGER PRIMARY KEY, album_id INTEGER, user_name TEXT, user_email TEXT, comment TEXT, is_approved INTEGER, created_at TEXT',
   'album_favorites'=>'id INTEGER PRIMARY KEY, album_id INTEGER, image_id INTEGER, email TEXT',
   'album_auth_tokens'=>'id INTEGER PRIMARY KEY, album_id INTEGER, token TEXT, expires_at TEXT',
   'categories'=>'id INTEGER PRIMARY KEY, name TEXT, created_at TEXT, updated_at TEXT',
   'packages'=>'id INTEGER PRIMARY KEY, category TEXT, name TEXT, price DECIMAL(10,2), features TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT',
   'tasks'=>'id INTEGER PRIMARY KEY, date TEXT, task TEXT, status TEXT, status_updated_by TEXT, created_at TEXT, updated_at TEXT',
   'enquiries'=>'id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, eventType TEXT, eventDate TEXT, message TEXT, created_at TEXT, updated_at TEXT',
   'captchas'=>'id INTEGER PRIMARY KEY, captcha_id TEXT, text TEXT, ip_address TEXT, created_at TEXT, expires_at TEXT',
   'login_attempts'=>'id INTEGER PRIMARY KEY, ip_address TEXT, attempts INTEGER, locked_until TEXT, created_at TEXT, updated_at TEXT',
   'action_logs'=>'id INTEGER PRIMARY KEY, action_name TEXT, action_date TEXT, ip_address TEXT, action_by_admin INTEGER, description TEXT, action_applied_for TEXT, reference_id INTEGER, created_at TEXT, updated_at TEXT',
   'hero_images'=>'id INTEGER PRIMARY KEY, image_url TEXT, display_order INTEGER, is_active INTEGER, created_at TEXT, updated_at TEXT',
  ] as $table=>$schema) $this->db->query('CREATE TABLE '.$table.' ('.$schema.')');
  require_once APPPATH.'Database/Migrations/'.StaffBaseline::MIGRATION.'.php';(new \App\Database\Migrations\CreateStaffSecurityBaseline())->up();
  $this->db->table('staff_security_state')->where('id',1)->update(['owner_role_id'=>7]);
  $this->db->table('roles')->insertBatch([['id'=>7,'name'=>'Owner','is_active'=>1],['id'=>1,'name'=>'Viewer','is_active'=>1],['id'=>3,'name'=>'Disabled','is_active'=>0]]);
  $this->db->table('permissions')->insertBatch([['id'=>11,'name'=>'Create','slug'=>'create'],['id'=>22,'name'=>'Read','slug'=>'read'],['id'=>33,'name'=>'Update','slug'=>'update'],['id'=>44,'name'=>'Delete','slug'=>'delete']]);
  foreach ([['Dashboard','dashboard'],['User List','user-list'],['User Roles','user-roles'],['Albums','albums'],['Categories','categories'],['Enquiries','enquiries'],['Tasks','tasks'],['Packages','packages'],['Action Logs','logs']] as $i=>[$name,$slug]) $this->db->table('modules')->insert(['id'=>$i+1,'name'=>$name,'slug'=>$slug,'parent_id'=>null,'is_sub_module'=>0,'url'=>'/admin/','icon'=>'','order'=>$i]);
  $this->hash=password_hash('fixture-password-123',PASSWORD_DEFAULT);
  foreach ([[1,7,1],[2,1,1],[3,7,0],[4,3,1]] as [$id,$role,$active]) $this->db->table('admins')->insert(['id'=>$id,'role_id'=>$role,'username'=>'staff'.$id,'email'=>'staff'.$id.'@example.test','password_hash'=>$this->hash,'watch_word'=>'legacy-fixture-only','is_active'=>$active,'two_factor_enabled'=>0]);
  foreach ([2,7,8] as $module) $this->grant($module,22);
  $this->owner=$this->session(1);$this->viewer=$this->session(2);
  $this->db->table('albums')->insertBatch([['id'=>10,'client_names'=>'Public fixture','category_id'=>1,'album_code'=>'publicevent','is_locked'=>0,'is_active'=>1,'is_download'=>1],['id'=>20,'client_names'=>'Private fixture','category_id'=>1,'album_code'=>'privateevent','is_locked'=>1,'is_active'=>1,'is_download'=>0]]);
  foreach ([10,20] as $id) $this->db->table('album_images')->insert(['id'=>$id,'album_id'=>$id,'filename'=>'fixture.webp','file_url'=>'uploads/albums/'.$id.'/fixture.webp','caption'=>'Fixture','created_at'=>gmdate('Y-m-d H:i:s')]);
  $this->db->table('album_auth_tokens')->insert(['album_id'=>20,'token'=>'guest-fixture-token','expires_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);
 }
 private function session(int $id): string {return (new StaffSessions())->issue($this->db->table('admins')->where('id',$id)->get()->getRowArray())['token'];}
 private function grant(int $module,int $permission): void {$this->db->table('role_module_permissions')->insert(['role_id'=>1,'module_id'=>$module,'permission_id'=>$permission]);}
 private function api(string $method,string $path,?string $token=null,array $body=[]){$h=['Content-Type'=>'application/json'];if($token)$h['Authorization']='Bearer '.$token;return $this->withHeaders($h)->withBodyFormat('json')->call($method,$path,$body);}
 public static function privateRoutes(): array {
  return [['GET','api/users'],['GET','api/users/1'],['GET','api/users/status/active'],['POST','api/users'],['PUT','api/users/2'],['DELETE','api/users/2'],['POST','api/users/2/change-password'],['POST','api/users/2/reset-password'],['PATCH','api/users/2/assign-role'],['PATCH','api/users/2/toggle-status'],['GET','api/permissions'],['GET','api/permissions/role/1'],['GET','api/permissions/menu/7'],['POST','api/permissions/check'],['POST','api/permissions/assign'],['POST','api/permissions/assign-bulk'],['DELETE','api/permissions/1/2/22'],['GET','api/roles/7'],['GET','api/roles/status/active'],['POST','api/roles'],['GET','api/dashboard/analytics'],['GET','api/tasks'],['POST','api/tasks'],['PUT','api/tasks/1'],['DELETE','api/tasks/1'],['GET','api/admin/packages'],['POST','api/admin/packages'],['PUT','api/admin/packages/1'],['PATCH','api/admin/packages/1/status'],['DELETE','api/admin/packages/1'],['GET','api/admin/albums'],['POST','api/admin/albums/10/images'],['GET','api/admin/albums/10/qr'],['GET','api/admin/categories'],['GET','api/action-logs'],['GET','api/admin/album-credentials'],['GET','api/admin/hero-images'],['GET','api/admin/homepage-images'],['GET','api/admin/gallery-preferences'],['POST','api/admin/enquiries'],['GET','api/enquiries'],['POST','api/admin/logout']];
 }
 #[DataProvider('privateRoutes')]
 public function testAnonymousAdminAccessIsRejected(string $method,string $path): void {$this->api($method,$path)->assertStatus(401);}
 public function testSlugPermissionAndRoleOneDoesNotBypass(): void {
  $this->api('GET','api/admin/packages',$this->viewer)->assertOK();$this->api('POST','api/admin/packages',$this->viewer,['category'=>'x','name'=>'x','price'=>'10'])->assertStatus(403);
  foreach(['api/dashboard/analytics','api/action-logs','api/admin/albums/10/qr'] as $path)$this->api('GET',$path,$this->viewer)->assertStatus(403);
  $this->grant(8,11);$this->api('POST','api/admin/packages',$this->viewer,['category'=>'x','name'=>'x','price'=>'10.25'])->assertOK();
 }
 public function testSpoofedRoleAndSecretFields(): void {
  $this->withHeaders(['X-Role-ID'=>'7'])->get('api/users')->assertStatus(401);
  foreach(['api/users','api/users/1','api/users/status/active','api/admin/profile-settings']as $path){$r=$this->api('GET',$path,$this->owner);$r->assertOK();$data=json_decode($r->response()->getBody(),true);$walk=function($v)use(&$walk){if(!is_array($v))return;foreach($v as $k=>$x){$this->assertNotContains($k,['password_hash','watch_word','token_hash','password_stamp','token']);$walk($x);}};$walk($data);}
 }
 public function testExpiryRevocationAccountRoleAndPasswordChanges(): void {
  $this->api('GET','api/admin/profile-settings',$this->viewer)->assertOK();$this->db->table('staff_sessions')->where('admin_id',2)->update(['expires_at'=>'2000-01-01 00:00:00']);$this->api('GET','api/users',$this->viewer)->assertStatus(401);
  $n=$this->session(2);(new StaffSessions())->revoke($n);$this->api('GET','api/users',$n)->assertStatus(401);
  $n=$this->session(2);$this->db->table('admins')->where('id',2)->update(['is_active'=>0]);$this->api('GET','api/users',$n)->assertStatus(401);
  $this->db->table('admins')->where('id',2)->update(['is_active'=>1]);$this->db->table('roles')->where('id',1)->update(['is_active'=>0]);$this->api('GET','api/users',$n)->assertStatus(401);
  $this->db->table('roles')->where('id',1)->update(['is_active'=>1]);$this->db->table('admins')->where('id',2)->update(['password_hash'=>password_hash('changed-fixture',PASSWORD_DEFAULT)]);$this->api('GET','api/users',$n)->assertStatus(401);
  foreach(['guest-fixture-token','old-encrypted-session']as $token)$this->api('GET','api/users',$token)->assertStatus(401);
 }
 public function testOwnerProtectionAndUnauthorizedGrants(): void {
  foreach([['PATCH','api/users/1/assign-role',['role_id'=>1]],['PATCH','api/users/1/toggle-status',[]],['DELETE','api/users/1',[]],['PATCH','api/roles/7/toggle-status',[]],['DELETE','api/roles/7',[]]]as[$m,$p,$body])$this->api($m,$p,$this->owner,$body)->assertStatus(409);
  $this->api('PATCH','api/users/2/assign-role',$this->viewer,['role_id'=>7])->assertStatus(403);$this->api('POST','api/permissions/assign',$this->viewer,['role_id'=>1,'module_id'=>8,'permission_ids'=>[11]])->assertStatus(403);
  $this->api('POST','api/permissions/check',$this->viewer,['role_id'=>7,'module_id'=>8,'permission_id'=>11])->assertStatus(403);$this->api('POST','api/permissions/assign',$this->owner,['role_id'=>7,'module_id'=>8,'permission_ids'=>[]])->assertStatus(409);
  $before=$this->db->table('role_module_permissions')->countAllResults();$this->api('POST','api/permissions/assign-bulk',$this->owner,['role_id'=>1,'assignments'=>[['module_id'=>8,'permission_ids'=>[]],['module_id'=>7,'permission_ids'=>[999]]]])->assertStatus(422);$this->assertSame($before,$this->db->table('role_module_permissions')->countAllResults());
  $this->api('POST','api/permissions/assign',$this->owner,['role_id'=>1,'module_id'=>8,'permission_ids'=>[11,22]])->assertOK();$this->assertSame(1,$this->db->table('staff_security_events')->countAllResults());
  $this->api('POST','api/admin/packages',$this->viewer,['category'=>'x','name'=>'x','price'=>'10'])->assertOK();$this->api('DELETE','api/permissions/1/8/11',$this->owner)->assertOK();$this->api('POST','api/admin/packages',$this->viewer,['category'=>'x','name'=>'x','price'=>'10'])->assertStatus(403);
 }
 public function testLastOwnerMayChangeOnlyWhenAnotherActiveOwnerExists(): void {
  $this->db->table('admins')->insert(['id'=>5,'role_id'=>7,'username'=>'otherowner','email'=>'owner@example.test','password_hash'=>$this->hash,'is_active'=>1,'two_factor_enabled'=>0]);$other=$this->session(5);
  $this->api('PATCH','api/users/1/toggle-status',$other)->assertOK();$this->api('GET','api/users',$this->owner)->assertStatus(401);$this->api('PATCH','api/users/5/toggle-status',$other)->assertStatus(409);
 }
 public function testPasswordAndLogoutRevokeWithoutPlaintextWrites(): void {
  $this->api('POST','api/users/1/change-password',$this->viewer,['old_password'=>'fixture-password-123','new_password'=>'another-fixture-pass'])->assertStatus(403);
  $this->api('POST','api/admin/change-password',$this->viewer,['currentPassword'=>'fixture-password-123','newPassword'=>'another-fixture-pass'])->assertOK();$this->api('GET','api/users',$this->viewer)->assertStatus(401);
  $this->assertSame('legacy-fixture-only',$this->db->table('admins')->where('id',2)->get()->getRowArray()['watch_word']);$this->api('POST','api/admin/logout',$this->owner)->assertOK();$this->api('GET','api/users',$this->owner)->assertStatus(401);$this->assertSame(1,$this->db->table('album_auth_tokens')->countAllResults());
 }
 public function testPublicGalleryAndGuestTokensRemainSeparate(): void {
  $this->api('GET','api/albums/code/publicevent/images')->assertOK();$this->api('GET','api/albums/code/privateevent/images')->assertStatus(401);$r=$this->api('GET','api/albums/code/privateevent/images','guest-fixture-token');$r->assertOK();$this->assertFalse(json_decode($r->response()->getBody(),true)['results']['images'][0]['isDownload']);$this->api('GET','api/albums/code/privateevent/images',$this->owner)->assertStatus(401);$this->api('GET','api/packages')->assertOK();$this->api('GET','api/categories')->assertOK();
 }
 public function testUploadAndQrFlowUseActualAuthorization(): void {
  $this->grant(4,11);$this->grant(4,22);ob_start();$img=imagecreatetruecolor(2,2);imagepng($img);$bytes=ob_get_clean();imagedestroy($img);
  $r=$this->api('POST','api/admin/albums/10/images',$this->viewer,['images'=>['data:image/png;base64,'.base64_encode($bytes)]]);$r->assertOK();$this->assertCount(1,json_decode($r->response()->getBody(),true)['results']['uploaded']);$this->assertSame(2,$this->db->table('album_images')->where('album_id',10)->countAllResults());
  $fake=new class{public string $url='';public function get($url,$options){$this->url=$url;return service('response')->setStatusCode(200)->setBody("\x89PNG\r\n\x1a\nfixture");}};\Config\Services::injectMock('curlrequest',$fake);$this->api('GET','api/admin/albums/10/qr',$this->viewer)->assertOK();$this->assertStringContainsString(urlencode('https://studio.example/albums/publicevent'),$fake->url);$this->api('GET','api/admin/albums/20/images',$this->viewer)->assertOK();
 }
 public function testBaselineDetectsDrift(): void {
  $this->assertSame([],StaffBaseline::inspect($this->db,7));$this->db->query('ALTER TABLE enquiries RENAME COLUMN eventType TO event_type');$this->assertContains('Missing column: enquiries.eventType',StaffBaseline::inspect($this->db,7));
 }
 private function loginFields(int $id): array {
  $cap='fixture-'.bin2hex(random_bytes(8));
  $this->db->table('captchas')->insert(['captcha_id'=>$cap,'text'=>'ABCDE','ip_address'=>'127.0.0.1','created_at'=>gmdate('Y-m-d H:i:s'),'expires_at'=>gmdate('Y-m-d H:i:s',time()+300)]);
  return ['username'=>'staff'.$id,'password'=>'fixture-password-123','captcha_id'=>$cap,'captcha_text'=>'ABCDE'];
 }
 public function testRealLoginAndHashedSessions(): void {
  $r=$this->api('POST','api/admin/login',null,$this->loginFields(2));$r->assertOK();$data=json_decode($r->response()->getBody(),true)['results'];
  $this->assertSame(28800,$data['expires_in']);$this->assertArrayNotHasKey('password_hash',$data['admin']);$this->assertArrayNotHasKey('watch_word',$data['admin']);
  $this->api('GET','api/users',$data['token'])->assertOK();
  $this->assertSame(0,$this->db->table('staff_sessions')->where('token_hash',$data['token'])->countAllResults());
  $this->api('POST','api/admin/login',null,$this->loginFields(3))->assertStatus(401);
  $this->api('POST','api/admin/login',null,$this->loginFields(4))->assertStatus(401);
 }
 public function testBoundTwoFactorChallengeAndReplay(): void {
  $this->db->table('admins')->where('id',2)->update(['two_factor_enabled'=>1]);
  $archive=[];\CodeIgniter\Events\Events::on('email',function($mail)use(&$archive){$archive=$mail;});
  $r=$this->api('POST','api/admin/login',null,$this->loginFields(2));$r->assertOK();$start=json_decode($r->response()->getBody(),true)['results'];
  $this->assertTrue($start['requires_2fa']);$this->assertArrayNotHasKey('token',$start);
  preg_match('/verification code is: ([0-9]{6})/',$archive['body']??'', $m);$this->assertCount(2,$m);$code=$m[1];
  $this->api('POST','api/admin/login',null,['admin_id'=>2,'2fa_code'=>$code])->assertStatus(400);
  $this->api('POST','api/admin/login',null,['admin_id'=>1,'login_challenge'=>$start['login_challenge'],'2fa_code'=>'000000'])->assertStatus(401);
  $r=$this->api('POST','api/admin/login',null,['admin_id'=>1,'login_challenge'=>$start['login_challenge'],'2fa_code'=>$code]);$r->assertOK();
  $this->assertSame(2,(int)json_decode($r->response()->getBody(),true)['results']['admin']['id']);
  $this->api('POST','api/admin/login',null,['login_challenge'=>$start['login_challenge'],'2fa_code'=>$code])->assertStatus(401);
  $this->assertSame(0,$this->db->table('staff_login_challenges')->where('code_hash',$code)->countAllResults());
 }
 public function testExpiredChallengeAttemptLimitAndMailFailure(): void {
  $this->db->table('admins')->where('id',2)->update(['two_factor_enabled'=>1]);
  $r=$this->api('POST','api/admin/login',null,$this->loginFields(2));$r->assertOK();$c=json_decode($r->response()->getBody(),true)['results']['login_challenge'];
  $this->db->table('staff_login_challenges')->update(['expires_at'=>'2000-01-01 00:00:00']);$this->api('POST','api/admin/login',null,['login_challenge'=>$c,'2fa_code'=>'000000'])->assertStatus(401);
  service('email')->returnValue=false;$this->api('POST','api/admin/login',null,$this->loginFields(2))->assertStatus(503);$this->assertSame(0,$this->db->table('staff_login_challenges')->countAllResults());
 }
 public function testAuditFailureRollsBackPermissionChange(): void {
  $before=$this->db->table('role_module_permissions')->countAllResults();
  $this->db->query("CREATE TRIGGER fail_security_audit BEFORE INSERT ON staff_security_events BEGIN SELECT RAISE(ABORT, 'fixture audit failure'); END");
  $this->api('POST','api/permissions/assign',$this->owner,['role_id'=>1,'module_id'=>8,'permission_ids'=>[11,22]])->assertStatus(503);
  $this->assertSame($before,$this->db->table('role_module_permissions')->countAllResults());
 }
 public function testCredentialResponsesAndStaffWriteResponsesAreSanitized(): void {
  $this->db->table('album_access')->insert(['album_id'=>20,'email'=>'guest@example.test','password_hash'=>$this->hash,'is_active'=>1]);
  $r=$this->api('GET','api/admin/album-credentials/20',$this->owner);$r->assertOK();$this->assertArrayNotHasKey('password_hash',json_decode($r->response()->getBody(),true)['results'][0]);
  $r=$this->api('POST','api/users',$this->owner,['username'=>'newstaff','email'=>'new@example.test','password'=>'fixture-new-password','role_id'=>1]);$r->assertStatus(201);$this->assertArrayNotHasKey('password_hash',json_decode($r->response()->getBody(),true)['results']);
  $id=(int)json_decode($r->response()->getBody(),true)['results']['id'];$session=$this->session($id);
  $this->api('POST','api/users/'.$id.'/reset-password',$this->owner,['new_password'=>'fixture-reset-password'])->assertOK();$this->api('GET','api/users',$session)->assertStatus(401);
  $r=$this->api('GET','api/users/2',$this->owner);$this->assertStringContainsString('no-store',$r->response()->getHeaderLine('Cache-Control'));
 }
 public function testMissingKeyFailsClosed(): void {
  config('StaffSecurity')->sessionKey='';$this->api('GET','api/users',$this->owner)->assertStatus(503);
 }

 private function command(string $class,array $options): array {
  $property=new ReflectionProperty(\CodeIgniter\CLI\CLI::class,'options');$property->setAccessible(true);$old=$property->getValue();$property->setValue(null,$options);
  ob_start();try {$result=(new $class(service('logger'),service('commands')))->run([]);$output=ob_get_contents();}finally{ob_end_clean();$property->setValue(null,$old);}return [$result,$output];
 }
 public function testPlaintextCleanupIsExplicitAndDoesNotPrintValues(): void {
  [$status,$output]=$this->command(\App\Commands\ClearPlaintextPasswords::class,[]);$this->assertSame(0,$status);$this->assertStringNotContainsString('legacy-fixture-only',$output);$this->assertSame(4,$this->db->table('admins')->where('watch_word','legacy-fixture-only')->countAllResults());
  [$status,$output]=$this->command(\App\Commands\ClearPlaintextPasswords::class,['apply'=>true]);$this->assertSame(0,$status);$this->assertSame(0,$this->db->table('admins')->where('watch_word','legacy-fixture-only')->countAllResults());$this->assertTrue(password_verify('fixture-password-123',$this->db->table('admins')->where('id',1)->get()->getRowArray()['password_hash']));
 }
 public function testRevokeCommandLeavesGuestTokensUntouched(): void {
  $this->command(\App\Commands\RevokeStaffSessions::class,[]);$this->api('GET','api/users',$this->owner)->assertOK();$this->command(\App\Commands\RevokeStaffSessions::class,['apply'=>true]);$this->api('GET','api/users',$this->owner)->assertStatus(401);$this->assertSame(1,$this->db->table('album_auth_tokens')->countAllResults());
 }
 public function testTargetedInstallerAndRepeatSafety(): void {
  foreach (array_reverse(StaffBaseline::TABLES) as $table) $this->db->query('DROP TABLE '.$table);
  [$status]=$this->command(\App\Commands\InstallStaffSecurity::class,['owner-role'=>'7']);$this->assertSame(0,$status);$this->assertFalse($this->db->tableExists('staff_sessions'));
  [$status]=$this->command(\App\Commands\InstallStaffSecurity::class,['owner-role'=>'7','apply'=>true]);$this->assertSame(0,$status);$this->assertSame(7,StaffAccess::ownerRoleId());
  $this->assertSame(1,$this->db->table('migrations')->countAllResults());$this->assertSame(4,$this->db->table('admins')->countAllResults());
  [$status]=$this->command(\App\Commands\InstallStaffSecurity::class,['owner-role'=>'7','apply'=>true]);$this->assertSame(0,$status);$this->assertSame(1,$this->db->table('migrations')->countAllResults());
  [$status]=$this->command(\App\Commands\InstallStaffSecurity::class,['owner-role'=>'1','apply'=>true]);$this->assertSame(1,$status);$this->assertSame(7,StaffAccess::ownerRoleId());
 }
 public function testSessionKeyUsesServerEnvironmentConvention(): void {
  $_ENV['staffsecurity.sessionKey']=str_repeat('environment-fixture-',3);
  try {$config=new \Config\StaffSecurity();$this->assertSame($_ENV['staffsecurity.sessionKey'],$config->sessionKey);} finally {unset($_ENV['staffsecurity.sessionKey']);}
 }

 public function testChallengeAttemptsAreBounded(): void {
  $this->db->table('admins')->where('id',2)->update(['two_factor_enabled'=>1]);$r=$this->api('POST','api/admin/login',null,$this->loginFields(2));$r->assertOK();$c=json_decode($r->response()->getBody(),true)['results']['login_challenge'];
  for($i=0;$i<5;$i++) $this->api('POST','api/admin/login',null,['login_challenge'=>$c,'2fa_code'=>'000000'])->assertStatus(401);
  $this->api('POST','api/admin/login',null,['login_challenge'=>$c,'2fa_code'=>'000000'])->assertStatus(429);
  $this->assertSame(5,(int)$this->db->table('staff_login_challenges')->get()->getRowArray()['attempts']);
 }
 public function testEveryRegisteredApiHasAPolicyAndAnImplementedHandler(): void {
  $routes=service('routes');$routes->loadRoutes();
  foreach(['GET','POST','PUT','PATCH','DELETE']as $verb)foreach($routes->getRoutes($verb)as $path=>$handler){
   if(!str_starts_with($path,'api/'))continue;
   if(!is_string($handler)||!str_contains($handler,'::'))continue;
   [$class,$method]=explode('::',$handler,2);$method=explode('/',$method)[0];
   $this->assertTrue(method_exists($class,$method),'Missing handler for '.$verb.' '.$path);
   $sample=preg_replace('/\([^)]*\)/','1',$path);$this->assertNotFalse(\App\Libraries\StaffPolicy::rule($verb,$sample),'Missing policy for '.$verb.' '.$path);
  }
 }
 public function testInvalidPricesAndUnsupportedApiFailClosed(): void {
  foreach(['-1','1.234','1e5','not-money']as $price)$this->api('POST','api/admin/packages',$this->owner,['category'=>'x','name'=>'x','price'=>$price])->assertStatus(422);
  $r=$this->api('POST','api/admin/login',null,$this->loginFields(2));$r->assertOK();$this->assertSame('',$r->response()->getHeaderLine('Set-Cookie'));
  $this->assertFalse(\App\Libraries\StaffPolicy::rule('GET','api/new-admin-api'));
  $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);$this->api('GET','api/new-admin-api',$this->owner);
 }

 public function testSuppliedStagingModuleInventoryWithoutRenamingOrNewGrants(): void {
  $this->db->table('role_module_permissions')->emptyTable();$this->db->table('modules')->emptyTable();
  foreach([
   [1,'Dashboard','dashboard',null],[2,'Enquiries','enquiries',null],[3,'Albums','albums',null],[4,'Categories','categories',null],
   [6,'User Management','users',null],[7,'Action Logs','logs',null],[8,'Settings','settings',null],
   [9,'All Albums','all-albums',3],[10,'Create Album','create-album',3],[11,'View Categories','view-categories',4],[12,'Create Category','create-category',4],
   [13,'User List','user-list',6],[14,'User Roles','user-roles',6],[15,'Access Privileges','access-privileges',6],
   [16,'Tasks','tasks',8],[17,'Packages','packages',8],
  ]as[$id,$name,$slug,$parent])$this->db->table('modules')->insert(['id'=>$id,'name'=>$name,'slug'=>$slug,'parent_id'=>$parent,'is_sub_module'=>$parent===null?0:1,'icon'=>'','url'=>'/admin/','order'=>$id]);
  $this->assertSame([],StaffBaseline::inspect($this->db,7));
  $this->grant(6,22); // A navigation parent is not permission to read staff records.
  $this->api('GET','api/users',$this->viewer)->assertStatus(403);
  $this->grant(13,22);$this->api('GET','api/users',$this->viewer)->assertOK();
  $check=$this->api('POST','api/permissions/check',$this->viewer,['role_id'=>1,'module_id'=>13,'permission_id'=>22]);$check->assertOK();$this->assertTrue(json_decode($check->response()->getBody(),true)['results']['has_permission']);
  $this->grant(14,22);$this->api('GET','api/roles',$this->viewer)->assertOK();
  $this->db->table('modules')->where('id',13)->update(['name'=>'Renamed display label']);
  $this->api('GET','api/users',$this->viewer)->assertOK();
  $this->api('GET','api/admin/hero-images',$this->viewer)->assertStatus(403);
  $this->api('GET','api/admin/hero-images',$this->owner)->assertOK();
  $this->assertSame(16,$this->db->table('modules')->countAllResults());
  $this->assertSame(3,$this->db->table('role_module_permissions')->countAllResults());
 }
 public function testMissingOrAmbiguousModuleSlugsFailClosed(): void {
  $this->db->table('modules')->where('id',2)->update(['slug'=>'unreviewed']);
  $this->api('GET','api/users',$this->viewer)->assertStatus(403);
  $this->assertContains('Module slug must exist exactly once for Users: user-list',StaffBaseline::inspect($this->db,7));
  $this->db->table('modules')->where('id',2)->update(['slug'=>'user-list']);
  $this->db->table('modules')->insert(['id'=>50,'name'=>'Duplicate','slug'=>'user-list','parent_id'=>null,'is_sub_module'=>0,'url'=>'/admin/','order'=>50]);
  $this->api('GET','api/users',$this->viewer)->assertStatus(403);
 }


 public function testStagingCommentAuthorizationAndPrivacy(): void {
  $body=['album_id'=>20,'user_name'=>'Guest Test','user_email'=>'guest@example.test','comment'=>'A lovely photograph'];
  $this->api('GET','api/albums/20/comments')->assertStatus(401);
  $this->api('POST','api/albums/comments',null,$body)->assertStatus(401);
  $this->api('POST','api/albums/comments','guest-fixture-token',$body)->assertStatus(201);
  $r=$this->api('GET','api/albums/20/comments','guest-fixture-token');$r->assertOK();
  $this->assertStringNotContainsString('guest@example.test',$r->response()->getBody());
  $id=$this->db->table('album_comments')->get()->getRowArray()['id'];
  $this->api('DELETE','api/albums/comments/'.$id)->assertStatus(401);
  $this->api('DELETE','api/albums/comments/'.$id,$this->viewer)->assertStatus(403);
  $this->api('DELETE','api/albums/comments/'.$id,$this->owner)->assertOK();
 }
 public function testStagingFavoritesScopeAndExpiry(): void {
  $this->db->table('album_access')->insert(['album_id'=>20,'email'=>'shared@example.test','password_hash'=>$this->hash,'is_active'=>1]);
  $this->api('POST','api/albums/20/favorites',null,['image_id'=>20])->assertStatus(401);
  $this->api('POST','api/albums/10/favorites','guest-fixture-token',['image_id'=>10])->assertStatus(401);
  $this->api('POST','api/albums/20/favorites','guest-fixture-token',['image_id'=>10])->assertStatus(404);
  $this->api('POST','api/albums/20/favorites','guest-fixture-token',['image_id'=>20])->assertStatus(201);
  $this->api('POST','api/albums/20/favorites','guest-fixture-token',['image_id'=>20])->assertStatus(409);
  $r=$this->api('GET','api/albums/20/favorites','guest-fixture-token');$r->assertOK();
  $this->assertCount(1,json_decode($r->response()->getBody(),true)['results']);
  $this->api('DELETE','api/albums/20/favorites','guest-fixture-token',['image_id'=>20])->assertOK();
  $this->db->table('album_auth_tokens')->update(['expires_at'=>'2000-01-01 00:00:00']);
  $this->api('GET','api/albums/20/favorites','guest-fixture-token')->assertStatus(401);
 }
 public function testStagingDownloadPermissionsAndBinaryResponse(): void {
  $this->api('GET','api/albums/all')->assertOK();
  $this->api('PATCH','api/admin/albums/20/download')->assertStatus(401);
  $this->api('PATCH','api/admin/albums/20/download',$this->viewer)->assertStatus(403);
  $this->api('GET','api/images/download/20/hd')->assertStatus(401);
  $this->api('GET','api/images/download/20/hd',$this->owner)->assertStatus(401);
  $this->api('GET','api/images/download/20/hd','guest-fixture-token')->assertStatus(403);
  $this->api('PATCH','api/admin/albums/20/download',$this->owner,['is_download'=>'invalid'])->assertStatus(422);
  $this->api('PATCH','api/admin/albums/20/download',$this->owner,['is_download'=>1])->assertOK();
  $this->assertSame(1,(int)$this->db->table('albums')->where('id',20)->get()->getRowArray()['is_download']);
  $folder=FCPATH.'uploads/albums/10';if(!is_dir($folder))mkdir($folder,0700,true);
  $image=imagecreatetruecolor(4,6);imagewebp($image,$folder.'/fixture.webp');imagedestroy($image);
  foreach(['normal','hd'] as $quality){$r=$this->api('GET','api/images/download/10/'.$quality);$r->assertOK();$this->assertStringStartsWith('RIFF',$r->response()->getBody());}
  $this->db->table('albums')->where('id',10)->update(['is_active'=>0]);
  $this->api('GET','api/images/download/10/hd')->assertStatus(404);
  $this->db->table('albums')->where('id',10)->update(['is_active'=>1]);
  $this->db->table('album_images')->where('id',10)->update(['file_url'=>'../outside.webp']);
  $this->api('GET','api/images/download/10/hd')->assertStatus(404);
  $privateFolder=FCPATH.'uploads/albums/20';if(!is_dir($privateFolder))mkdir($privateFolder,0700,true);
  copy($folder.'/fixture.webp',$privateFolder.'/fixture.webp');
  $r=$this->api('GET','api/images/download/20/hd','guest-fixture-token');$r->assertOK();
  $this->assertStringStartsWith('RIFF',$r->response()->getBody());
  $this->db->table('album_auth_tokens')->update(['expires_at'=>'2000-01-01 00:00:00']);
  $this->api('GET','api/images/download/20/hd','guest-fixture-token')->assertStatus(401);
 }

 public function testStagingActionLogPaginationEnvelope(): void {
  $r=$this->api('GET','api/action-logs',$this->owner);$r->assertOK();
  $value=json_decode($r->response()->getBody(),true)['results'];
  $this->assertArrayHasKey('data',$value);$this->assertArrayHasKey('pagination',$value);
 }

 public function testProductionEnquiryContractPreservesConfirmedRecordId(): void {
  $mail=new class {public function __call($name,$args){return $this;}public function send(){return true;}};
  \Config\Services::injectMock('email',$mail);
  $payload=['name'=>'Fixture Guest','email'=>'fixture@example.test','phone'=>'1234567890','eventType'=>'Wedding','eventDate'=>'2027-01-01','message'=>'Fixture enquiry only'];
  $ids=[];
  foreach([1,2] as $attempt){
   $r=$this->api('POST','api/enquiries',null,$payload);$r->assertStatus(201);
   $value=json_decode($r->response()->getBody(),true)['results'];
   $this->assertIsInt($value['id']);$this->assertGreaterThan(0,$value['id']);
   $this->assertSame($payload['email'],$this->db->table('enquiries')->where('id',$value['id'])->get()->getRowArray()['email']);
   $ids[]=$value['id'];
  }
  $this->assertNotSame($ids[0],$ids[1]);
  $this->api('GET','api/admin/enquiries')->assertStatus(401);
  $r=$this->api('GET','api/admin/enquiries',$this->owner);$r->assertOK();
  $this->assertCount(2,json_decode($r->response()->getBody(),true)['results']);
 }

 public function testPrivateBusinessInstallerOnlyAppliesSelectedStage(): void {
  $grants=$this->db->table('role_module_permissions')->countAllResults();
  [$status]=$this->command(\App\Commands\InstallPrivateBusiness::class,['stage'=>'documents']);$this->assertSame(1,$status);
  [$status]=$this->command(\App\Commands\InstallPrivateBusiness::class,['stage'=>'clients']);$this->assertSame(0,$status);$this->assertFalse($this->db->tableExists('biz_clients'));
  foreach(['clients','documents','payments']as$stage){
   [$status]=$this->command(\App\Commands\InstallPrivateBusiness::class,['stage'=>$stage,'apply'=>true]);$this->assertSame(0,$status);
   [$status]=$this->command(\App\Commands\InstallPrivateBusiness::class,['stage'=>$stage,'apply'=>true]);$this->assertSame(0,$status);
  }
  $this->assertSame(3,$this->db->table('migrations')->countAllResults());$this->assertSame($grants,$this->db->table('role_module_permissions')->countAllResults());$this->assertSame(7,StaffAccess::ownerRoleId());
  $this->db->query('DROP TABLE biz_allocations');
  [$status]=$this->command(\App\Commands\InstallPrivateBusiness::class,['stage'=>'payments','apply'=>true]);$this->assertSame(1,$status);$this->assertSame(3,$this->db->table('migrations')->countAllResults());
 }
}

