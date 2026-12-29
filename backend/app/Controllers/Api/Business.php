<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\{Utils,StaffAccess};
use App\Libraries\Business\{Records,Documents,Money,Pdf};
use CodeIgniter\HTTP\ResponseInterface;
class Business extends BaseController
{
    private function run(callable $work)
    {
        try {
            $actor=StaffAccess::authorize();if($actor instanceof ResponseInterface)return $actor;
            if(!db_connect()->tableExists('biz_state'))return Utils::formatApiResponse(null,'The private business module is not installed. Apply only its reviewed migrations.',503);
            return $work($actor);
        } catch(\Throwable $e) {
            if(!in_array($e->getCode(),[400,401,403,404,409,422],true))log_message('error','Private business operation failed: {type}', ['type'=>get_class($e)]);
            $code=in_array($e->getCode(),[400,401,403,404,409,422],true)?$e->getCode():503;
            return Utils::formatApiResponse(null,$code===503?'Business operation unavailable. Check the private module, PDF dependencies and server logs without exposing client data.':$e->getMessage(),$code);
        }
    }
    private function body(): array {$body=$this->request->getJSON(true);if(!is_array($body)||!($this->request->getJSON() instanceof \stdClass))throw new \RuntimeException('Send a JSON object.',422);return $body;}
    private function key(): string {return $this->request->getHeaderLine('Idempotency-Key');}
    public function capabilities(){return $this->run(function($actor){$caps=[];foreach(Records::CAPS as$name=>$slug)foreach(['READ','CREATE','UPDATE']as$action)$caps[$name][strtolower($action)]=Records::permitted($actor,$name,$action);return Utils::formatApiResponse($caps);});}
    public function workspace()
    {
        return $this->run(function($actor){
            $db=db_connect();$page=max(1,min(100000,(int)($this->request->getGet('page')??1)));$limit=25;$result=['page'=>$page,'page_size'=>$limit,'collections'=>[]];
            foreach(['clients'=>['biz_clients','clients'],'events'=>['biz_events','events'],'documents'=>['biz_documents','documents'],'payments'=>['biz_payments','finance']] as $name=>[$table,$cap]){
                if(!Records::permitted($actor,$cap)||!$db->tableExists($table))continue;
                $builder=$db->table($table);if($name==='documents')$builder->select('id,kind,event_id,source_id,version,status,number,total_paise,issued_at,created_at');
                $total=$builder->countAllResults(false);$rows=$builder->orderBy('id','DESC')->limit($limit,($page-1)*$limit)->get()->getResultArray();
                foreach($rows as&$row){
                    if($name==='events'){
                        $row['services']=json_decode($row['services_json'],true);$row['deliverables']=json_decode($row['deliverables_json'],true);unset($row['services_json'],$row['deliverables_json']);
                        if(!Records::permitted($actor,'finance'))unset($row['agreed_paise'],$row['schedule_json']);
                        else{$row['agreed_amount']=Money::format((int)$row['agreed_paise']);$row['schedule']=json_decode($row['schedule_json'],true);unset($row['schedule_json']);}
                        $row['sessions']=$db->table('biz_sessions')->where('event_id',$row['id'])->get()->getResultArray();
                        $row['album_ids']=array_map('intval',array_column($db->table('biz_album_links')->where('event_id',$row['id'])->get()->getResultArray(),'album_id'));
                    }
                    if($name==='documents'){
                        $row['amount']=Money::format((int)$row['total_paise']);
                        if($row['kind']==='invoice'&&Records::permitted($actor,'finance')){$sum=(int)($db->table('biz_allocations')->selectSum('amount_paise','amount')->where('invoice_id',$row['id'])->get()->getRowArray()['amount']??0);$row['balance_due']=Money::format((int)$row['total_paise']-$sum);}
                    }
                    if($name==='payments'){$sum=(int)($db->table('biz_allocations')->selectSum('amount_paise','amount')->where('payment_id',$row['id'])->get()->getRowArray()['amount']??0);$row['amount']=Money::format((int)$row['amount_paise']);$row['unallocated']=Money::format((int)$row['amount_paise']-$sum);unset($row['reference_key']);}
                }unset($row);
                $result['collections'][$name]=['rows'=>$rows,'total'=>$total,'pages'=>max(1,(int)ceil($total/$limit))];
            }
            return Utils::formatApiResponse($result);
        });
    }
    public function settings(){return $this->run(function($actor){Records::require($actor,'settings');$result=Documents::settings();$result['logo_data']=Documents::logoData($result['business']['logo_id']?(int)$result['business']['logo_id']:null);$result['next_numbers']=array_column(db_connect()->table('biz_sequences')->get()->getResultArray(),'next_value','kind');return Utils::formatApiResponse($result);});}
    public function saveSettings(){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::saveSettings($this->body(),$this->key())));}
    public function logo(){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::logo($this->body(),$this->key())));}
    public function saveClient($id=0){return $this->run(fn($actor)=>Utils::formatApiResponse(Records::client($this->body(),$this->key(),(int)$id)));}
    public function saveEvent($id=0){return $this->run(fn($actor)=>Utils::formatApiResponse(Records::event($this->body(),$this->key(),(int)$id)));}
    public function sessions($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Records::sessions((int)$id,$this->body(),$this->key())));}
    public function albums($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Records::albums((int)$id,$this->body(),$this->key())));}
    public function quote(){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::draft($this->body(),$this->key(),'quote')));}
    public function invoice(){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::draft($this->body(),$this->key(),'invoice')));}
    public function edit($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::edit((int)$id,$this->body(),$this->key())));}
    public function issue($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::issue((int)$id,$this->body(),$this->key())));}
    public function accept($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::accept((int)$id,$this->body(),$this->key())));}
    public function payment(){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::payment($this->body(),$this->key())));}
    public function allocate($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::allocate((int)$id,$this->body(),$this->key())));}
    public function receipt($id){return $this->run(fn($actor)=>Utils::formatApiResponse(Documents::receipt((int)$id,$this->body(),$this->key())));}
    public function document($id)
    {return $this->run(function($actor)use($id){Records::require($actor,'documents');$r=Records::read('biz_documents',(int)$id);unset($r['pdf_b64']);$r['snapshot']=Documents::snapshot($r);$r['draft']=json_decode($r['draft_json'],true);unset($r['snapshot_json'],$r['draft_json']);$r['history']=db_connect()->table('biz_document_history')->select('action, actor_id, created_at')->where('document_id',$id)->orderBy('id')->get()->getResultArray();$r['logo_data']=Documents::logoData($r['snapshot']['business']['logo_id']?(int)$r['snapshot']['business']['logo_id']:null);return Utils::formatApiResponse($r);});}
    public function pdf($id)
    {return $this->run(function($actor)use($id){Records::require($actor,'documents');$r=Records::read('biz_documents',(int)$id);$pdf=$r['status']==='draft'?Pdf::render(Documents::snapshot($r),true):base64_decode($r['pdf_b64'],true);if(!$pdf||!str_starts_with($pdf,'%PDF-'))throw new \RuntimeException('Saved document unavailable.',503);return $this->response->setHeader('Content-Type','application/pdf')->setHeader('Content-Disposition','attachment; filename="'.($r['number']??'Draft-'.$r['id']).'.pdf"')->setHeader('Cache-Control','private, no-store, max-age=0')->setHeader('X-Content-Type-Options','nosniff')->setBody($pdf);});}
    public function eventBalance($id)
    {return $this->run(function($actor)use($id){Records::require($actor,'finance');$event=Records::read('biz_events',(int)$id);$db=db_connect();$received=(int)($db->table('biz_payments')->selectSum('amount_paise','amount')->where('event_id',$id)->get()->getRowArray()['amount']??0);$allocated=(int)($db->table('biz_allocations a')->join('biz_payments p','p.id=a.payment_id')->selectSum('a.amount_paise','amount')->where('p.event_id',$id)->get()->getRowArray()['amount']??0);$invoice=$db->table('biz_documents')->where(['event_id'=>$id,'kind'=>'invoice','status'=>'issued'])->get()->getRowArray();$total=$invoice?(int)$invoice['total_paise']:(int)$event['agreed_paise'];return Utils::formatApiResponse(['received'=>Money::format($received),'unallocated'=>Money::format($received-$allocated),'balance_due'=>Money::format(max(0,$total-$received)),'credit'=>Money::format(max(0,$received-$total)),'invoice_balance_due'=>$invoice?Money::format($total-$allocated):null]);});}
}
