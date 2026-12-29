<?php
namespace App\Libraries\Business;
final class Documents
{
    public static function settings(): array
    {$r=Records::read('biz_settings',1);return ['version'=>(int)$r['version'],'business'=>json_decode($r['data_json'],true,512,JSON_THROW_ON_ERROR)];}
    public static function saveSettings(array $body,string $key): array
    {
        return Records::write('settings',$body,$key,'settings','UPDATE',function($db,$actor)use($body){
            $old=self::settings();if((int)($body['version']??0)!==$old['version'])throw new \RuntimeException('Settings changed. Reload before saving.',409);
            $data=[];foreach(['name'=>255,'tagline'=>255,'website'=>255,'phone'=>60,'address'=>2000,'terms'=>10000,'payment_details'=>2000] as $field=>$max)$data[$field]=Records::string($body,$field,$max,in_array($field,['name','phone','address'],true));
            $data['numbering_verified']=($body['numbering_verified']??false)===true;
            $data['payment_verified']=($body['payment_verified']??false)===true;
            if($data['payment_verified']&&$data['payment_details']==='')throw new \RuntimeException('Enter and verify payment details first.',422);
            if(!in_array($body['tax_mode']??'', ['unconfigured','non_tax'],true))throw new \RuntimeException('GST tax invoices are blocked pending verified business requirements.',422);
            $data['tax_mode']=$body['tax_mode'];$data['invoice_type']=$data['tax_mode']==='non_tax'?'commercial_non_tax':'unconfigured';
            $data['prefixes']=[];foreach(['quote','invoice','receipt'] as $kind){$prefix=$body['prefixes'][$kind]??null;if(!is_string($prefix)||!preg_match('/^[A-Z][A-Z0-9-]{1,15}$/D',$prefix))throw new \RuntimeException('Use distinct uppercase document prefixes.',422);$data['prefixes'][$kind]=$prefix;}
            if(count(array_unique($data['prefixes']))!==3)throw new \RuntimeException('Document prefixes must be distinct.',422);
            $data['logo_id']=$old['business']['logo_id'];
            foreach($body['next_numbers']??[] as $kind=>$next){if(!in_array($kind,['quote','invoice','receipt'],true)||!is_int($next)||$next<1||$next>999999999)throw new \RuntimeException('Invalid next document number.',422);$current=$db->table('biz_sequences')->where('kind',$kind)->get()->getRowArray();if($next<(int)$current['next_value'])throw new \RuntimeException('Document numbering cannot move backwards.',409);$db->table('biz_sequences')->where('kind',$kind)->update(['next_value'=>$next]);}
            $version=$old['version']+1;$db->table('biz_settings')->where('id',1)->update(['data_json'=>json_encode($data,JSON_THROW_ON_ERROR),'version'=>$version]);
            Records::audit($db,$actor,'settings version','settings',1,['version'=>$version]);return ['version'=>$version];
        });
    }
    public static function logo(array $body,string $key): array
    {
        return Records::write('logo',$body,$key,'settings','UPDATE',function($db,$actor)use($body){
            $value=Records::string($body,'image',2800000);
            if(!preg_match('#^data:image/(png|jpeg);base64,([a-zA-Z0-9+/=\r\n]+)$#D',$value,$m))throw new \RuntimeException('Upload a PNG or JPEG logo up to 2 MB.',422);
            $bytes=base64_decode($m[2],true);$info=$bytes===false?false:@getimagesizefromstring($bytes);
            if(!$info||strlen($bytes)>2097152||!in_array($info[2],[IMAGETYPE_PNG,IMAGETYPE_JPEG],true)||$info['mime']!=='image/'.$m[1]||$info[0]>2048||$info[1]>2048||$info[0]*$info[1]>4194304)throw new \RuntimeException('Invalid logo content or dimensions.',422);
            $image=@imagecreatefromstring($bytes);if(!$image)throw new \RuntimeException('Cannot decode logo.',422);
            imagesavealpha($image,true);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);$digest=hash('sha256',$png);
            $dir=WRITEPATH.'business-logos/';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new \RuntimeException('Private logo storage is unavailable.',503);
            $file=$dir.$digest.'.png';if(!is_file($file)){if(file_put_contents($file,$png,LOCK_EX)!==strlen($png))throw new \RuntimeException('Could not save logo.',503);chmod($file,0600);}
            $r=$db->table('biz_logos')->where('digest',$digest)->get()->getRowArray();
            if(!$r){$db->table('biz_logos')->insert(['digest'=>$digest,'mime'=>'image/png','created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$db->insertID();}else $id=(int)$r['id'];
            $settings=self::settings();$settings['business']['logo_id']=$id;$version=$settings['version']+1;
            $db->table('biz_settings')->where('id',1)->update(['data_json'=>json_encode($settings['business'],JSON_THROW_ON_ERROR),'version'=>$version]);
            Records::audit($db,$actor,'new logo version','logo',$id,['digest'=>$digest]);return ['logo_id'=>$id,'version'=>$version];
        });
    }
    public static function logoData(?int $id): ?string
    {
        if(!$id)return null;$r=Records::read('biz_logos',$id);$file=WRITEPATH.'business-logos/'.$r['digest'].'.png';
        if(!is_file($file)||!hash_equals($r['digest'],hash_file('sha256',$file)))throw new \RuntimeException('The saved logo version is unavailable.',503);
        return 'data:image/png;base64,'.base64_encode(file_get_contents($file));
    }
    public static function draft(array $body,string $key,string $kind): array
    {
        if(!in_array($kind,['quote','invoice'],true))throw new \RuntimeException('Invalid document type.',422);
        return Records::write('draft:'.$kind,$body,$key,$kind==='quote'?'quotes':'issue','CREATE',function($db,$actor)use($body,$kind){
            Records::require($actor,'documents');$event=Records::read('biz_events',(int)($body['event_id']??0));$source=null;
            if($kind==='invoice'){
                $source=Records::read('biz_documents',(int)($body['quote_id']??0));
                if($source['kind']!=='quote'||$source['status']!=='accepted'||(int)$source['event_id']!==(int)$event['id'])throw new \RuntimeException('Choose an accepted quote for this event.',422);
                $frozen=json_decode($source['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
                $data=$frozen['package'];$total=(int)$source['total_paise'];
            }elseif(!empty($body['revision_of'])){
                $source=Records::read('biz_documents',(int)$body['revision_of']);
                if($source['kind']!=='quote'||$source['status']==='draft'||(int)$source['event_id']!==(int)$event['id'])throw new \RuntimeException('Choose an issued quote to revise.',422);
                $data=json_decode($source['snapshot_json'],true,512,JSON_THROW_ON_ERROR)['package'];$total=(int)$source['total_paise'];
            }else{
                $total=Money::parse($body['amount']??null);
                $data=['services'=>Records::list($body['services']??json_decode($event['services_json'],true)), 'deliverables'=>Records::list($body['deliverables']??json_decode($event['deliverables_json'],true)), 'terms'=>Records::string($body,'terms',10000,false), 'schedule'=>Records::schedule($body['schedule']??[], $total)];
                if($data['terms']==='')$data['terms']=$event['terms']!==''?$event['terms']:self::settings()['business']['terms'];
            }
            if($total<=0)throw new \RuntimeException('The package total must be greater than zero.',422);
            $db->table('biz_documents')->insert(['kind'=>$kind,'event_id'=>$event['id'],'source_id'=>$source['id']??null,'version'=>1,'status'=>'draft','number'=>null,'draft_json'=>json_encode($data,JSON_THROW_ON_ERROR),'snapshot_json'=>null,'pdf_b64'=>null,'total_paise'=>$total,'issued_at'=>null,'created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$db->insertID();
            Records::audit($db,$actor,'create draft','document',$id,['kind'=>$kind,'source_id'=>$source['id']??null]);return ['id'=>$id,'status'=>'draft','version'=>1];
        });
    }
    public static function edit(int $id,array $body,string $key): array
    {
        return Records::write('edit:'.$id,$body,$key,'quotes','UPDATE',function($db,$actor)use($id,$body){
            Records::require($actor,'documents');$r=Records::read('biz_documents',$id);
            if($r['kind']!=='quote'||$r['status']!=='draft')throw new \RuntimeException('Issued documents cannot be edited. Create a new quote version.',409);
            if((int)($body['version']??0)!==(int)$r['version'])throw new \RuntimeException('This draft changed. Reload first.',409);
            $total=Money::parse($body['amount']??null);if($total<=0)throw new \RuntimeException('The total must be greater than zero.',422);
            $data=['services'=>Records::list($body['services']??[]),'deliverables'=>Records::list($body['deliverables']??[]),'terms'=>Records::string($body,'terms',10000,false),'schedule'=>Records::schedule($body['schedule']??[],$total)];
            $db->table('biz_documents')->where('id',$id)->update(['draft_json'=>json_encode($data,JSON_THROW_ON_ERROR),'total_paise'=>$total,'version'=>(int)$r['version']+1]);
            Records::audit($db,$actor,'edit draft','document',$id,['version'=>(int)$r['version']+1,'before_paise'=>(int)$r['total_paise'],'after_paise'=>$total]);return ['id'=>$id,'version'=>(int)$r['version']+1];
        });
    }
    public static function snapshot(array $r): array
    {
        if($r['snapshot_json']!==null)return json_decode($r['snapshot_json'],true,512,JSON_THROW_ON_ERROR);
        $event=Records::read('biz_events',(int)$r['event_id']);$client=Records::read('biz_clients',(int)$event['client_id']);$s=self::settings();$business=$s['business'];
        if(!$business['payment_verified'])$business['payment_details']='';
        return ['schema'=>1,'kind'=>$r['kind'],'number'=>$r['number']??'Draft','issued_at'=>$r['issued_at'],'settings_version'=>$s['version'],'business'=>$business,'client'=>array_intersect_key($client,array_flip(['id','name','email','phone','address'])),'event'=>array_intersect_key($event,array_flip(['id','name','start_date','venue'])),'sessions'=>db_connect()->table('biz_sessions')->where('event_id',$event['id'])->get()->getResultArray(),'package'=>json_decode($r['draft_json'],true,512,JSON_THROW_ON_ERROR),'total_paise'=>(int)$r['total_paise'],'balance_at_issue_paise'=>(int)$r['total_paise']];
    }
    private static function number($db,string $kind,array $settings): string
    {
        $r=$db->table('biz_sequences')->where('kind',$kind)->get()->getRowArray();$next=(int)$r['next_value'];
        if($next>999999999)throw new \RuntimeException('Document sequence limit reached.',409);
        $number=$settings['prefixes'][$kind].'-'.gmdate('Y').'-'.str_pad((string)$next,6,'0',STR_PAD_LEFT);
        $db->table('biz_sequences')->where('kind',$kind)->update(['next_value'=>$next+1]);return $number;
    }
    public static function issue(int $id,array $body,string $key): array
    {
        return Records::write('issue:'.$id,$body,$key,'issue','CREATE',function($db,$actor)use($id,$body){
            Records::require($actor,'documents');$r=Records::read('biz_documents',$id);
            if($r['status']!=='draft')throw new \RuntimeException('This document has already been issued.',409);
            if((int)($body['version']??0)!==(int)$r['version'])throw new \RuntimeException('This draft changed. Reload first.',409);
            $settings=self::settings()['business'];
            if(!($settings['numbering_verified']??false))throw new \RuntimeException('Owner must verify document numbering before issuance.',422);
            if($r['kind']==='invoice'){
                if($settings['tax_mode']!=='non_tax'||$settings['invoice_type']!=='commercial_non_tax')throw new \RuntimeException('Owner must explicitly configure non-tax commercial documents. GST tax invoices are not configured.',422);
                if($db->table('biz_documents')->where(['event_id'=>$r['event_id'],'kind'=>'invoice','status'=>'issued'])->countAllResults())throw new \RuntimeException('This event already has an issued invoice. Corrections require a reviewed credit-note workflow.',409);
            }
            $r['number']=self::number($db,$r['kind'],$settings);$r['issued_at']=gmdate('Y-m-d H:i:s');$snapshot=self::snapshot($r);
            $pdf=Pdf::render($snapshot,false);
            $db->table('biz_documents')->where('id',$id)->update(['invoice_event_id'=>$r['kind']==='invoice'?(int)$r['event_id']:null,'status'=>'issued','number'=>$r['number'],'issued_at'=>$r['issued_at'],'snapshot_json'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'pdf_b64'=>base64_encode($pdf),'version'=>(int)$r['version']+1]);
            self::history($db,$actor,$id,'issued',['number'=>$r['number'],'snapshot_hash'=>hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR)),'pdf_hash'=>hash('sha256',$pdf)]);
            return ['id'=>$id,'status'=>'issued','number'=>$r['number'],'version'=>(int)$r['version']+1];
        });
    }
    public static function accept(int $id,array $body,string $key): array
    {
        return Records::write('accept:'.$id,$body,$key,'quotes','UPDATE',function($db,$actor)use($id,$body){
            Records::require($actor,'documents');$r=Records::read('biz_documents',$id);
            if($r['kind']!=='quote'||$r['status']!=='issued')throw new \RuntimeException('Only an issued quote can be accepted.',409);
            $note=Records::string($body,'confirmation',1000);$db->table('biz_documents')->where('id',$id)->update(['status'=>'accepted']);
            self::history($db,$actor,$id,'accepted',['confirmation'=>$note]);return ['id'=>$id,'status'=>'accepted'];
        });
    }
    public static function history($db,array $actor,int $id,string $action,array $details): void
    {
        if(!$db->table('biz_document_history')->insert(['document_id'=>$id,'action'=>$action,'actor_id'=>$actor['id'],'created_at'=>gmdate('Y-m-d H:i:s'),'details_json'=>json_encode($details,JSON_THROW_ON_ERROR)]))throw new \RuntimeException('Could not record immutable document history.',503);
        Records::audit($db,$actor,$action,'document',$id,$details);
    }
    public static function payment(array $body,string $key): array
    {
        return Records::write('payment',$body,$key,'payments','CREATE',function($db,$actor)use($body){
            Records::require($actor,'finance');$event=Records::read('biz_events',(int)($body['event_id']??0));$amount=Money::parse($body['amount']??null);if($amount<=0)throw new \RuntimeException('Payment must be greater than zero.',422);
            $method=Records::string($body,'method',40);if(!in_array($method,['cash','bank_transfer','upi','card','cheque'],true))throw new \RuntimeException('Select a payment method.',422);
            $reference=Records::string($body,'reference',120,$method!=='cash');$fingerprint=$reference===''?null:hash('sha256',$method.'|'.strtolower($reference));
            if($fingerprint&&$db->table('biz_payments')->where('reference_key',$fingerprint)->countAllResults())throw new \RuntimeException('This payment reference is already recorded.',409);
            $purpose=$body['purpose']??'instalment';if(!in_array($purpose,['advance','instalment','balance'],true))throw new \RuntimeException('Invalid payment purpose.',422);
            $db->table('biz_payments')->insert(['event_id'=>$event['id'],'amount_paise'=>$amount,'paid_on'=>Records::date($body['paid_on']??null),'method'=>$method,'reference'=>$reference,'reference_key'=>$fingerprint,'purpose'=>$purpose,'created_at'=>gmdate('Y-m-d H:i:s')]);$id=(int)$db->insertID();
            Records::audit($db,$actor,'record payment','payment',$id,['amount_paise'=>$amount,'event_id'=>$event['id'],'purpose'=>$purpose]);return ['id'=>$id,'amount'=>Money::format($amount)];
        });
    }
    public static function allocate(int $paymentId,array $body,string $key): array
    {
        return Records::write('allocate:'.$paymentId,$body,$key,'payments','CREATE',function($db,$actor)use($paymentId,$body){
            Records::require($actor,'finance');$payment=Records::read('biz_payments',$paymentId);$invoice=Records::read('biz_documents',(int)($body['invoice_id']??0));$amount=Money::parse($body['amount']??null);
            if($invoice['kind']!=='invoice'||$invoice['status']!=='issued'||(int)$payment['event_id']!==(int)$invoice['event_id'])throw new \RuntimeException('Payment and issued invoice must belong to the same event.',422);
            $paid=(int)($db->table('biz_allocations')->selectSum('amount_paise','amount')->where('payment_id',$paymentId)->get()->getRowArray()['amount']??0);
            $allocated=(int)($db->table('biz_allocations')->selectSum('amount_paise','amount')->where('invoice_id',$invoice['id'])->get()->getRowArray()['amount']??0);
            if($amount<=0||$amount>(int)$payment['amount_paise']-$paid||$amount>(int)$invoice['total_paise']-$allocated)throw new \RuntimeException('Allocation exceeds the payment available or invoice balance.',409);
            $existing=$db->table('biz_allocations')->where(['payment_id'=>$paymentId,'invoice_id'=>$invoice['id']])->get()->getRowArray();
            if($existing)$db->table('biz_allocations')->where('id',$existing['id'])->update(['amount_paise'=>(int)$existing['amount_paise']+$amount]);
            else $db->table('biz_allocations')->insert(['payment_id'=>$paymentId,'invoice_id'=>$invoice['id'],'amount_paise'=>$amount,'created_at'=>gmdate('Y-m-d H:i:s')]);
            Records::audit($db,$actor,'allocate payment','payment',$paymentId,['invoice_id'=>$invoice['id'],'amount_paise'=>$amount]);return ['payment_id'=>$paymentId,'invoice_id'=>(int)$invoice['id'],'balance_due'=>Money::format((int)$invoice['total_paise']-$allocated-$amount)];
        });
    }
    public static function receipt(int $paymentId,array $body,string $key): array
    {
        return Records::write('receipt:'.$paymentId,$body,$key,'issue','CREATE',function($db,$actor)use($paymentId){
            Records::require($actor,'finance');Records::require($actor,'documents');$payment=Records::read('biz_payments',$paymentId);
            if($db->table('biz_documents')->where(['kind'=>'receipt','source_id'=>$paymentId])->countAllResults())throw new \RuntimeException('This payment already has a receipt.',409);
            $settings=self::settings()['business'];if(!($settings['numbering_verified']??false))throw new \RuntimeException('Owner must verify document numbering before issuance.',422);$number=self::number($db,'receipt',$settings);$now=gmdate('Y-m-d H:i:s');
            $r=['payment_receipt_id'=>$paymentId,'kind'=>'receipt','event_id'=>$payment['event_id'],'source_id'=>$paymentId,'version'=>1,'status'=>'issued','number'=>$number,'draft_json'=>json_encode(['services'=>[],'deliverables'=>[],'terms'=>'','schedule'=>[]]),'snapshot_json'=>null,'pdf_b64'=>null,'total_paise'=>$payment['amount_paise'],'issued_at'=>$now,'created_at'=>$now];
            $snapshot=self::snapshot($r);$snapshot['payment']=array_intersect_key($payment,array_flip(['id','paid_on','amount_paise','method','reference','purpose']));$r['snapshot_json']=json_encode($snapshot,JSON_THROW_ON_ERROR);$pdf=Pdf::render($snapshot,false);$r['pdf_b64']=base64_encode($pdf);
            $db->table('biz_documents')->insert($r);$id=(int)$db->insertID();self::history($db,$actor,$id,'issued',['number'=>$number,'payment_id'=>$paymentId,'pdf_hash'=>hash('sha256',$pdf)]);return ['id'=>$id,'number'=>$number,'status'=>'issued'];
        });
    }
}
