<?php
use CodeIgniter\Test\{CIUnitTestCase,FeatureTestTrait};
use Config\Database;
use App\Libraries\StaffSessions;
use App\Libraries\Business\{Schema,Money,Pdf};
final class BusinessFlowTest extends CIUnitTestCase
{
    use FeatureTestTrait;
    private string $owner;private string $finance;private string $editor;
    protected function setUp(): void
    {
        parent::setUp();config('StaffSecurity')->sessionKey=str_repeat('offline-fixture-',4);
        config('Database')->tests=array_replace(config('Database')->tests,['database'=>':memory:','DBDriver'=>'SQLite3','DBPrefix'=>'','DBDebug'=>true]);
        $this->db=Database::connect('tests',false);$this->assertSame(':memory:',$this->db->database);
        foreach([
            'admins'=>'id INTEGER PRIMARY KEY,role_id INTEGER,username TEXT,email TEXT,password_hash TEXT,is_active INTEGER,two_factor_enabled INTEGER',
            'roles'=>'id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER',
            'modules'=>'id INTEGER PRIMARY KEY,name TEXT,slug TEXT,parent_id INTEGER,is_sub_module INTEGER,icon TEXT,url TEXT,"order" INTEGER',
            'permissions'=>'id INTEGER PRIMARY KEY,slug TEXT,name TEXT',
            'role_module_permissions'=>'id INTEGER PRIMARY KEY,role_id INTEGER,module_id INTEGER,permission_id INTEGER',
            'albums'=>'id INTEGER PRIMARY KEY,album_code TEXT,is_active INTEGER',
        ]as$table=>$schema)$this->db->query('CREATE TABLE '.$table.' ('.$schema.')');
        require_once APPPATH.'Database/Migrations/2026_12_28_000005_CreateStaffSecurityBaseline.php';(new \App\Database\Migrations\CreateStaffSecurityBaseline())->up();
        $this->db->table('staff_security_state')->where('id',1)->update(['owner_role_id'=>7]);
        $this->db->table('roles')->insertBatch([['id'=>7,'name'=>'Owner','is_active'=>1],['id'=>2,'name'=>'Finance','is_active'=>1],['id'=>3,'name'=>'Editor','is_active'=>1]]);
        $hash=password_hash('offline-test-password',PASSWORD_DEFAULT);
        foreach([[1,7],[2,2],[3,3]]as[$id,$role])$this->db->table('admins')->insert(['id'=>$id,'role_id'=>$role,'username'=>'Fixture '.$id,'email'=>'fixture'.$id.'@example.test','password_hash'=>$hash,'is_active'=>1,'two_factor_enabled'=>0]);
        $this->db->table('permissions')->insertBatch([['id'=>1,'name'=>'Read','slug'=>'read'],['id'=>2,'name'=>'Create','slug'=>'create'],['id'=>3,'name'=>'Update','slug'=>'update']]);
        $forge=Database::forge($this->db);Schema::stage1($forge);Schema::stage2($forge);Schema::stage3($forge);
        // This isolated fixture explicitly verifies example numbering; the migration default remains unverified.
        $configuration=json_decode($this->db->table('biz_settings')->where('id',1)->get()->getRowArray()['data_json'],true);$configuration['numbering_verified']=true;$configuration['prefixes']=['quote'=>'EXAMPLE-Q','invoice'=>'EXAMPLE-I','receipt'=>'EXAMPLE-R'];$this->db->table('biz_settings')->where('id',1)->update(['data_json'=>json_encode($configuration)]);
        foreach(['business-documents'=>[1],'business-finance-read'=>[1],'business-issue'=>[2],'business-payments'=>[2],'business-quotes'=>[1,2,3]]as$slug=>$ids)foreach($ids as$id)$this->grant(2,$slug,$id);
        foreach(['business-clients','business-events'] as$slug){$this->grant(3,$slug,1);$this->grant(3,$slug,2);$this->grant(3,$slug,3);}
        $sessions=new StaffSessions();$tokens=[];foreach([1,2,3]as$id)$tokens[$id]=$sessions->issue($this->db->table('admins')->where('id',$id)->get()->getRowArray())['token'];
        [$this->owner,$this->finance,$this->editor]=[$tokens[1],$tokens[2],$tokens[3]];
        $this->db->table('albums')->insert(['id'=>16,'album_code'=>'existingevent','is_active'=>1]);
    }
    private function grant(int $role,string $slug,int $permission): void
    {$module=$this->db->table('modules')->where('slug',$slug)->get()->getRowArray();$this->db->table('role_module_permissions')->insert(['role_id'=>$role,'module_id'=>$module['id'],'permission_id'=>$permission]);}
    private function api(string $method,string $path,?string $token=null,array $body=[],?string $key=null)
    {$headers=['Content-Type'=>'application/json','Idempotency-Key'=>$key??bin2hex(random_bytes(16))];if($token)$headers['Authorization']='Bearer '.$token;return $this->withHeaders($headers)->withBodyFormat('json')->call($method,'api/admin/business/'.$path,$body?:['request'=>'empty']);}
    private function data($r): array{return json_decode($r->response()->getBody(),true,512,JSON_THROW_ON_ERROR)['results'];}
    private function event(): int
    {
        $r=$this->api('POST','clients',$this->owner,['name'=>'Example client','email'=>'client@example.test','phone'=>'1234567890','address'=>'Example address']);$r->assertOK();$client=$this->data($r)['id'];
        $r=$this->api('POST','events',$this->owner,['client_id'=>$client,'name'=>'Example event','start_date'=>'2027-02-01','venue'=>'Example venue','services'=>['Photography','Event coverage'],'deliverables'=>['Edited digital gallery'],'agreed_amount'=>'1000.10','schedule'=>[['label'=>'Advance','due_on'=>'2027-01-01','amount'=>'300.00']],'terms'=>'Agreed example terms']);$r->assertOK();return $this->data($r)['id'];
    }
    private function quote(int $event): int
    {$r=$this->api('POST','quotes',$this->owner,['event_id'=>$event,'amount'=>'1000.10','services'=>['Photography'],'deliverables'=>['Digital gallery'],'terms'=>'Example agreed terms']);$r->assertOK();return $this->data($r)['id'];}
    private function issuedQuote(int $event): int
    {$id=$this->quote($event);$this->api('POST','documents/'.$id.'/issue',$this->owner,['version'=>1])->assertOK();$this->api('POST','documents/'.$id.'/accept',$this->owner,['confirmation'=>'Accepted by consenting test client via email'])->assertOK();return $id;}
    private function settings(array $changes=[]): array
    {$s=$this->data($this->api('GET','settings',$this->owner));$body=array_replace($s['business'],$changes,['version'=>$s['version']]);return $body;}
    private function invoice(int $event,int $quote): int
    {$this->api('PUT','settings',$this->owner,$this->settings(['tax_mode'=>'non_tax']))->assertOK();$r=$this->api('POST','invoices',$this->owner,['event_id'=>$event,'quote_id'=>$quote]);$r->assertOK();$id=$this->data($r)['id'];$this->api('POST','documents/'.$id.'/issue',$this->owner,['version'=>1])->assertOK();return $id;}
    public function testPrivateRoutesDenyAnonymousAndCrossRoleAccess(): void
    {
        foreach([['GET','workspace'],['GET','settings'],['GET','documents/1/pdf'],['POST','clients'],['POST','payments'],['PUT','settings']]as[$m,$p])$this->api($m,$p)->assertStatus(401);
        $this->api('GET','settings',$this->finance)->assertStatus(403);
        $this->api('POST','payments',$this->editor,['event_id'=>1,'amount'=>'10.00'])->assertStatus(403);
        $event=$this->event();$id=$this->quote($event);
        $this->api('GET','documents/'.$id,$this->editor)->assertStatus(403);
        $this->api('GET','documents/'.$id.'/pdf',$this->editor)->assertStatus(403);
        $this->api('POST','documents/'.$id.'/issue',$this->editor,['version'=>1])->assertStatus(403);
        $r=$this->api('GET','workspace',$this->editor);$r->assertOK();$row=$this->data($r)['collections']['events']['rows'][0];
        foreach(['agreed_paise','agreed_amount','schedule','schedule_json']as$field)$this->assertArrayNotHasKey($field,$row);
        $this->assertArrayNotHasKey('payments',$this->data($r)['collections']);
        $this->db->table('admins')->where('id',2)->update(['is_active'=>0]);$this->api('GET','capabilities',$this->finance)->assertStatus(401);
    }
    public function testMoneyRejectsFloatsAndInvalidAmounts(): void
    {
        $this->assertSame(100010,Money::parse('1000.10'));$this->assertSame('1000.10',Money::format(100010));
        foreach([1.23,123,'-1','1e4','1.001','01.00','1,000','9999999999','NaN']as$bad){try{Money::parse($bad);$this->fail('Invalid amount accepted');}catch(\RuntimeException $e){$this->assertSame(422,$e->getCode());}}
    }
    public function testRecordsPreserveAlbumAndPreventStaleUpdates(): void
    {
        $event=$this->event();$this->api('PUT','events/'.$event.'/albums',$this->owner,['version'=>1,'album_ids'=>[16]])->assertOK();
        $this->assertSame('existingevent',$this->db->table('albums')->where('id',16)->get()->getRowArray()['album_code']);
        $this->api('PUT','events/'.$event.'/albums',$this->owner,['version'=>2,'album_ids'=>[999]])->assertStatus(404);
        $this->assertSame(1,$this->db->table('biz_album_links')->countAllResults());
        $this->api('PUT','events/'.$event.'/sessions',$this->owner,['version'=>2,'sessions'=>[['name'=>'Morning','starts_at'=>'2027-02-01 09:00:00','ends_at'=>'2027-02-01 10:00:00','venue'=>'Example venue']]])->assertOK();
        $row=$this->db->table('biz_events')->where('id',$event)->get()->getRowArray();
        $body=['client_id'=>$row['client_id'],'name'=>'Updated','version'=>(int)$row['version'],'services'=>[],'deliverables'=>[]];
        $this->api('PUT','events/'.$event,$this->editor,$body)->assertOK();
        $this->api('PUT','events/'.$event,$this->editor,$body)->assertStatus(409);
    }
    public function testQuoteIsUnpricedAndIssuedHistoryIsFrozen(): void
    {
        $event=$this->event();$id=$this->issuedQuote($event);$r=$this->data($this->api('GET','documents/'.$id,$this->owner));
        $snapshot=$r['snapshot'];$pdfBefore=$this->api('GET','documents/'.$id.'/pdf',$this->owner);$pdfBefore->assertOK();$bytes=$pdfBefore->response()->getBody();$this->assertStringStartsWith('%PDF-',$bytes);$this->assertTrue(str_contains($bytes,'Manrope'),'PDF must embed the brand body font.');$this->assertTrue(str_contains($bytes,'Cormorant'),'PDF must embed the brand display font.');
        $html=Pdf::html($snapshot);$this->assertSame(1,substr_count($html,'INR '));$this->assertStringNotContainsString('unit_price',$html);
        $this->api('PUT','settings',$this->owner,$this->settings(['name'=>'Updated business','terms'=>'New terms']))->assertOK();
        $this->db->table('biz_clients')->where('id',$snapshot['client']['id'])->update(['name'=>'Changed client']);
        $this->api('PUT','documents/'.$id,$this->owner,['amount'=>'1.00','version'=>2])->assertStatus(409);
        $after=$this->data($this->api('GET','documents/'.$id,$this->owner));$this->assertSame($snapshot,$after['snapshot']);
        $this->assertSame($bytes,$this->api('GET','documents/'.$id.'/pdf',$this->owner)->response()->getBody());
        $r=$this->api('POST','quotes',$this->owner,['event_id'=>$event,'revision_of'=>$id]);$r->assertOK();$new=$this->data($r)['id'];$this->assertNotSame($id,$new);
        $this->assertSame('accepted',$this->db->table('biz_documents')->where('id',$id)->get()->getRowArray()['status']);
        $this->api('POST','quotes',$this->owner,['event_id'=>$event,'amount'=>'100','services'=>[['name'=>'Photo','price'=>'100']]])->assertStatus(422);
    }
    public function testTaxDecisionIsExplicitAndNoFakePaymentDetails(): void
    {
        $event=$this->event();$quote=$this->issuedQuote($event);$r=$this->api('POST','invoices',$this->owner,['event_id'=>$event,'quote_id'=>$quote]);$r->assertOK();$id=$this->data($r)['id'];
        $this->api('POST','documents/'.$id.'/issue',$this->owner,['version'=>1])->assertStatus(422);
        $this->assertSame('draft',$this->db->table('biz_documents')->where('id',$id)->get()->getRowArray()['status']);
        $settings=$this->settings();$this->assertSame('',$settings['payment_details']);$this->assertFalse($settings['payment_verified']);
        $this->api('PUT','settings',$this->owner,$this->settings(['tax_mode'=>'gst']))->assertStatus(422);
        $this->api('PUT','settings',$this->owner,$this->settings(['payment_verified'=>true]))->assertStatus(422);
    }
    public function testAdvanceInstalmentsAllocationsAndReceiptsNeverDoubleCount(): void
    {
        $event=$this->event();$quote=$this->issuedQuote($event);
        $payment=['event_id'=>$event,'amount'=>'300.00','paid_on'=>'2027-01-01','method'=>'upi','reference'=>'fixture-transfer-1','purpose'=>'advance'];$key=str_repeat('a',32);
        $r=$this->api('POST','payments',$this->finance,$payment,$key);$r->assertOK();$id=$this->data($r)['id'];
        $same=$this->api('POST','payments',$this->finance,$payment,$key);$same->assertOK();$this->assertSame($id,$this->data($same)['id']);$this->assertSame(1,$this->db->table('biz_payments')->countAllResults());
        $this->api('POST','payments',$this->finance,array_replace($payment,['amount'=>'301.00']),$key)->assertStatus(409);
        $this->api('POST','payments',$this->finance,$payment)->assertStatus(409);
        $r=$this->api('POST','payments/'.$id.'/receipt',$this->finance);$r->assertOK();$receipt=$this->data($r)['id'];$this->api('GET','documents/'.$receipt.'/pdf',$this->finance)->assertOK();
        $invoice=$this->invoice($event,$quote);$allocation=['invoice_id'=>$invoice,'amount'=>'300.00'];$allocKey=str_repeat('b',32);
        $this->api('POST','payments/'.$id.'/allocate',$this->finance,$allocation,$allocKey)->assertOK();
        $this->api('POST','payments/'.$id.'/allocate',$this->finance,$allocation,$allocKey)->assertOK();
        $this->api('POST','payments/'.$id.'/allocate',$this->finance,['invoice_id'=>$invoice,'amount'=>'0.01'])->assertStatus(409);
        $balance=$this->data($this->api('GET','events/'.$event.'/balance',$this->finance));$this->assertSame('300.00',$balance['received']);$this->assertSame('700.10',$balance['balance_due']);$this->assertSame('700.10',$balance['invoice_balance_due']);$this->assertSame('0.00',$balance['unallocated']);
        $this->api('POST','payments/'.$id.'/receipt',$this->finance)->assertStatus(409);
        $r=$this->api('POST','invoices',$this->finance,['event_id'=>$event,'quote_id'=>$quote]);$r->assertOK();$second=$this->data($r)['id'];$this->api('POST','documents/'.$second.'/issue',$this->finance,['version'=>1])->assertStatus(409);
    }
    public function testNumberingRetriesAndAuditFailureRollback(): void
    {
        $event=$this->event();$id=$this->quote($event);$key=str_repeat('x',32);
        $r=$this->api('POST','documents/'.$id.'/issue',$this->finance,['version'=>1],$key);$r->assertOK();$number=$this->data($r)['number'];
        $retry=$this->api('POST','documents/'.$id.'/issue',$this->finance,['version'=>1],$key);$retry->assertOK();$this->assertSame($number,$this->data($retry)['number']);
        $next=$this->quote($event);$this->api('POST','documents/'.$next.'/issue',$this->finance,['version'=>1])->assertOK();$this->assertSame(2,$this->db->table('biz_documents')->where('status','issued')->countAllResults());
        $settings=$this->settings();$settings['next_numbers']=['quote'=>1];$this->api('PUT','settings',$this->owner,$settings)->assertStatus(409);
        $draft=$this->quote($event);$this->db->query("CREATE TRIGGER fail_business_audit BEFORE INSERT ON biz_audit BEGIN SELECT RAISE(ABORT,'fixture audit failure'); END");
        $this->api('POST','documents/'.$draft.'/issue',$this->finance,['version'=>1])->assertStatus(503);
        $this->assertSame('draft',$this->db->table('biz_documents')->where('id',$draft)->get()->getRowArray()['status']);
        $this->assertSame(3,(int)$this->db->table('biz_sequences')->where('kind','quote')->get()->getRowArray()['next_value']);
    }

    public function testConcurrentNumbersAndDuplicatePaymentRace(): void
    {
        if(!function_exists('proc_open')){$this->markTestSkipped('proc_open unavailable; concurrent process test needs staging execution.');return;}
        $event=$this->event();$first=$this->quote($event);$second=$this->quote($event);
        $path=sys_get_temp_dir().DIRECTORY_SEPARATOR.'rashmi-business-race-'.bin2hex(random_bytes(8)).'.sqlite';
        $copy=new \SQLite3($path);$this->db->connID->backup($copy);$copy->close();
        try{
            $run=function(array $jobs) use($path){$processes=[];
                foreach($jobs as$job){$pipes=[];$process=proc_open([PHP_BINARY,'-d','extension=sqlite3','-d','extension=gd',__DIR__.'/concurrency-worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,ROOTPATH);$this->assertIsResource($process);fwrite($pipes[0],json_encode($job+['database'=>$path,'token'=>$this->finance],JSON_THROW_ON_ERROR));fclose($pipes[0]);$processes[]=[$process,$pipes];}
                $out=[];foreach($processes as[$process,$pipes]){$text=stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($process);$this->assertSame(0,$status,$stderr.' '.$text);$value=json_decode($text,true,512,JSON_THROW_ON_ERROR);$this->assertTrue($value['ok']);$out[]=$value;}return $out;
            };
            $numbers=$run([['operation'=>'issue','id'=>$first,'key'=>str_repeat('c',32)],['operation'=>'issue','id'=>$second,'key'=>str_repeat('d',32)]]);
            $this->assertNotSame($numbers[0]['number'],$numbers[1]['number']);
            $payment=['operation'=>'payment','key'=>str_repeat('p',32),'body'=>['event_id'=>$event,'amount'=>'100.00','paid_on'=>'2027-01-01','method'=>'upi','reference'=>'concurrent-fixture','purpose'=>'advance']];
            $duplicates=$run([$payment,$payment]);$this->assertSame($duplicates[0]['id'],$duplicates[1]['id']);
            $check=new \SQLite3($path);$this->assertSame(1,$check->querySingle('SELECT COUNT(*) FROM biz_payments'));$this->assertSame(3,$check->querySingle("SELECT next_value FROM biz_sequences WHERE kind='quote'"));$check->close();
        }finally{foreach([$path,$path.'-wal',$path.'-shm']as$file)if(is_file($file))unlink($file);}
    }
    public function testDatabaseGuardsProtectIssuedSnapshotsAndPaymentRows(): void
    {
        $event=$this->event();$id=$this->issuedQuote($event);$before=$this->db->table('biz_documents')->where('id',$id)->get()->getRowArray();
        foreach([fn()=> $this->db->table('biz_documents')->where('id',$id)->update(['total_paise'=>1]), fn()=> $this->db->table('biz_documents')->where('id',$id)->delete()] as $mutation){try{$this->assertFalse($mutation());}catch(\CodeIgniter\Database\Exceptions\DatabaseException $e){$this->assertStringContainsString('Immutable business record',$e->getMessage());}}
        $this->assertSame($before['pdf_b64'],$this->db->table('biz_documents')->where('id',$id)->get()->getRowArray()['pdf_b64']);
    }
    public function testLogoVersionsDoNotChangeIssuedPdf(): void
    {
        ob_start();$im=imagecreatetruecolor(4,4);imagepng($im);$png=ob_get_clean();imagedestroy($im);
        $this->api('POST','logo',$this->editor,['image'=>'data:image/png;base64,'.base64_encode($png)])->assertStatus(403);
        $this->api('POST','logo',$this->owner,['image'=>'data:image/png;base64,'.base64_encode('not an image')])->assertStatus(422);
        $r=$this->api('POST','logo',$this->owner,['image'=>'data:image/png;base64,'.base64_encode($png)]);$r->assertOK();$first=$this->data($r)['logo_id'];
        $event=$this->event();$id=$this->issuedQuote($event);$before=$this->api('GET','documents/'.$id.'/pdf',$this->owner)->response()->getBody();
        ob_start();$im=imagecreatetruecolor(8,8);imagepng($im);$other=ob_get_clean();imagedestroy($im);
        $this->api('POST','logo',$this->owner,['image'=>'data:image/png;base64,'.base64_encode($other)])->assertOK();
        $snapshot=$this->data($this->api('GET','documents/'.$id,$this->owner))['snapshot'];$this->assertSame($first,$snapshot['business']['logo_id']);
        $this->assertSame($before,$this->api('GET','documents/'.$id.'/pdf',$this->owner)->response()->getBody());
        $this->assertSame(2,$this->db->table('biz_logos')->countAllResults());
    }
    public function testExistingIssuedQuoteAndReceiptAreServedWithoutRerendering(): void
    {
        $event=$this->event();$quote=$this->quote($event);$row=$this->db->table('biz_documents')->where('id',$quote)->get()->getRowArray();
        $snapshot=\App\Libraries\Business\Documents::snapshot($row);
        $snapshot['package']['services']=['Enagement photography','Live Steaming'];
        $historical=Pdf::render($snapshot,false);
        // A trailing comment distinguishes stored history without shifting xref offsets.
        $historical.="\n% Historical issued document fixture\n";
        foreach(['quote','receipt']as$kind){
            $stored=$row;unset($stored['id']);$stored['kind']=$kind;$stored['status']='issued';$stored['number']='EXAMPLE-HISTORY-'.$kind;
            $stored['snapshot_json']=json_encode($snapshot,JSON_THROW_ON_ERROR);$stored['pdf_b64']=base64_encode($historical);$stored['issued_at']='2026-12-01 10:00:00';
            $this->db->table('biz_documents')->insert($stored);$id=(int)$this->db->insertID();
            $this->db->table('biz_document_history')->insert(['document_id'=>$id,'action'=>'issued','actor_id'=>1,'created_at'=>'2026-12-01 10:00:00','details_json'=>'{}']);
            $history=$this->db->table('biz_document_history')->where('document_id',$id)->get()->getResultArray();
            $download=$this->api('GET','documents/'.$id.'/pdf',$this->owner);$download->assertOK();$this->assertSame($historical,$download->response()->getBody());
            $returned=$this->data($this->api('GET','documents/'.$id,$this->owner));$this->assertSame(['Enagement photography','Live Steaming'],$returned['snapshot']['package']['services']);
            $this->assertSame($history,$this->db->table('biz_document_history')->where('document_id',$id)->get()->getResultArray());
        }
    }
}
