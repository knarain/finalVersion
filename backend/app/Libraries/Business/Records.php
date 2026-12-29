<?php
namespace App\Libraries\Business;
use App\Libraries\{StaffAccess,StaffChanges,StaffSessions};
final class Records
{
    public const CAPS=['clients'=>'business-clients','events'=>'business-events','documents'=>'business-documents','quotes'=>'business-quotes','finance'=>'business-finance-read','payments'=>'business-payments','issue'=>'business-issue','settings'=>'business-settings'];
    public static function permitted(array $actor,string $cap,string $action='READ'): bool
    {
        if ($cap==='settings') return StaffAccess::isOwner($actor);
        return isset(self::CAPS[$cap]) && StaffAccess::allowedSlug((int)$actor['role_id'],self::CAPS[$cap],$action);
    }
    public static function require(array $actor,string $cap,string $action='READ'): void
    {if (!self::permitted($actor,$cap,$action)) throw new \RuntimeException('You do not have this business permission.',403);}
    public static function read(string $table,int $id): array
    {$r=db_connect()->table($table)->where('id',$id)->get()->getRowArray();if(!$r)throw new \RuntimeException('Record not found.',404);return $r;}
    public static function string(array $data,string $key,int $max=255,bool $required=true): string
    {$v=$data[$key]??'';if(!is_string($v)||strlen($v)>$max||($required&&trim($v)===''))throw new \RuntimeException('Check '.$key.'.',422);return trim($v);}
    public static function list($value): array
    {
        if(!is_array($value)||!array_is_list($value)||count($value)>100)throw new \RuntimeException('Services and deliverables must be unpriced text lists.',422);
        foreach($value as $v)if(!is_string($v)||trim($v)===''||strlen($v)>500||preg_match('/(?:\x{20B9}|\bINR\b|\bRs[. ]|unit[ _-]?price|unit[ _-]?rate|margin|profit)/iu',$v))throw new \RuntimeException('List the included service without prices or internal financial details.',422);
        // Only these explicit photography-label typos are corrected on new saves.
        // Names, existing records, issued snapshots and stored PDFs are never rewritten.
        return array_map(fn($v)=>preg_replace(['/\bEnagement\b/u','/\bLive Steaming\b/u'],['Engagement','Live Streaming'],trim($v)),$value);
    }
    public static function date($value,bool $nullable=false): ?string
    {if($nullable&&($value===null||$value===''))return null;if(!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)||date('Y-m-d',strtotime($value))!==$value)throw new \RuntimeException('Use a valid date.',422);return $value;}
    public static function schedule($rows,int $total): array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>50)throw new \RuntimeException('Invalid payment schedule.',422);
        $out=[];$sum=0;
        foreach($rows as $r){if(!is_array($r))throw new \RuntimeException('Invalid schedule item.',422);$amount=Money::parse($r['amount']??null);$sum+=$amount;$out[]=['label'=>self::string($r,'label',100),'due_on'=>self::date($r['due_on']??null),'amount_paise'=>$amount];}
        if($sum>$total)throw new \RuntimeException('The payment schedule exceeds the package total.',422);
        return $out;
    }
    public static function write(string $operation,array $body,string $key,string $cap,string $permission,callable $work): array
    {
        if(!preg_match('/^[a-zA-Z0-9_-]{16,80}$/D',$key))throw new \RuntimeException('A valid Idempotency-Key is required. Retry with the same key.',422);
        return StaffChanges::run(function($db,$actor) use($operation,$body,$key,$cap,$permission,$work){
            self::require($actor,$cap,$permission);
            if(!$db->tableExists('biz_state'))throw new \RuntimeException('The private business migrations are not installed.',503);
            if($db->DBDriver==='MySQLi')$db->query('SELECT id FROM biz_state WHERE id=1 FOR UPDATE')->getRowArray();
            else $db->table('biz_state')->where('id',1)->set('lock_version','lock_version+1',false)->update();
            $canonical=function($v)use(&$canonical){if(!is_array($v))return $v;if(!array_is_list($v))ksort($v);return array_map($canonical,$v);};
            $hash=hash('sha256',json_encode($canonical($body),JSON_THROW_ON_ERROR));
            $prior=$db->table('biz_operations')->where(['actor_id'=>$actor['id'],'operation'=>$operation,'request_key'=>$key])->get()->getRowArray();
            if($prior){if(!hash_equals($prior['request_hash'],$hash))throw new \RuntimeException('This request key was already used with different values.',409);return json_decode($prior['result_json'],true,512,JSON_THROW_ON_ERROR);}
            $result=$work($db,$actor);
            if(!$db->table('biz_operations')->insert(['actor_id'=>$actor['id'],'operation'=>$operation,'request_key'=>$key,'request_hash'=>$hash,'result_json'=>json_encode($result,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('Could not record this operation.',503);
            return $result;
        },false);
    }
    public static function audit($db,array $actor,string $action,string $type,int $id,array $details=[]): void
    {if(!$db->table('biz_audit')->insert(['actor_id'=>$actor['id'],'actor_name'=>$actor['username'],'action'=>$action,'entity_type'=>$type,'entity_id'=>$id,'details_json'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')]))throw new \RuntimeException('Could not record business history.',503);}
    public static function client(array $body,string $key,int $id=0): array
    {
        return self::write('client:'.$id,$body,$key,'clients',$id?'UPDATE':'CREATE',function($db,$actor)use($body,$id){
            $data=['name'=>self::string($body,'name'),'email'=>self::string($body,'email',255,false),'phone'=>self::string($body,'phone',60,false),'address'=>self::string($body,'address',2000,false),'updated_at'=>gmdate('Y-m-d H:i:s')];
            if($data['email']!==''&&!filter_var($data['email'],FILTER_VALIDATE_EMAIL))throw new \RuntimeException('Check email.',422);
            if($id){$old=self::read('biz_clients',$id);if((int)($body['version']??0)!==(int)$old['version'])throw new \RuntimeException('This client changed. Reload before saving.',409);$data['version']=(int)$old['version']+1;$db->table('biz_clients')->where('id',$id)->update($data);}
            else{$data+=['version'=>1,'created_at'=>$data['updated_at']];$db->table('biz_clients')->insert($data);$id=(int)$db->insertID();}
            self::audit($db,$actor,'save','client',$id,['version'=>$data['version']]);return ['id'=>$id,'version'=>$data['version']];
        });
    }
    public static function event(array $body,string $key,int $id=0): array
    {
        return self::write('event:'.$id,$body,$key,'events',$id?'UPDATE':'CREATE',function($db,$actor)use($body,$id){
            $client=self::read('biz_clients',(int)($body['client_id']??0));
            $data=['client_id'=>$client['id'],'name'=>self::string($body,'name'),'start_date'=>self::date($body['start_date']??null,true),'venue'=>self::string($body,'venue',2000,false),'services_json'=>json_encode(self::list($body['services']??[]),JSON_THROW_ON_ERROR),'deliverables_json'=>json_encode(self::list($body['deliverables']??[]),JSON_THROW_ON_ERROR),'terms'=>self::string($body,'terms',10000,false),'updated_at'=>gmdate('Y-m-d H:i:s')];
            $old=$id?self::read('biz_events',$id):null;
            if($old&&(int)($body['version']??0)!==(int)$old['version'])throw new \RuntimeException('This event changed. Reload before saving.',409);
            $hasMoney=array_key_exists('agreed_amount',$body)||array_key_exists('schedule',$body);
            if($hasMoney){self::require($actor,'finance');$total=Money::parse($body['agreed_amount']??Money::format((int)($old['agreed_paise']??0)));$data+=['agreed_paise'=>$total,'schedule_json'=>json_encode(self::schedule($body['schedule']??[], $total),JSON_THROW_ON_ERROR)];}
            elseif(!$id)$data+=['agreed_paise'=>0,'schedule_json'=>'[]'];
            if($old&&$old['client_id']!=$client['id']&&$db->tableExists('biz_documents')&&$db->table('biz_documents')->where('event_id',$id)->countAllResults())throw new \RuntimeException('An event with documents cannot move to another client.',409);
            if($id){$data['version']=(int)$old['version']+1;$db->table('biz_events')->where('id',$id)->update($data);}
            else{$data+=['version'=>1,'created_at'=>$data['updated_at']];$db->table('biz_events')->insert($data);$id=(int)$db->insertID();}
            self::audit($db,$actor,'save','event',$id,['version'=>$data['version'],'before_paise'=>$old['agreed_paise']??null,'after_paise'=>$data['agreed_paise']??($old['agreed_paise']??null)]);return ['id'=>$id,'version'=>$data['version']];
        });
    }
    public static function sessions(int $eventId,array $body,string $key): array
    {
        return self::write('sessions:'.$eventId,$body,$key,'events','UPDATE',function($db,$actor)use($body,$eventId){
            $event=self::read('biz_events',$eventId);if((int)($body['version']??0)!==(int)$event['version'])throw new \RuntimeException('Event changed. Reload first.',409);$rows=$body['sessions']??null;
            if(!is_array($rows)||!array_is_list($rows)||count($rows)>100)throw new \RuntimeException('Invalid sessions.',422);
            $clean=[];foreach($rows as $r){$start=self::string($r,'starts_at',19);$end=self::string($r,'ends_at',19);foreach([$start,$end]as$d)if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D',$d)||date('Y-m-d H:i:s',strtotime($d))!==$d)throw new \RuntimeException('Use valid session timestamps.',422);if($end<$start)throw new \RuntimeException('Session end must follow its start.',422);$clean[]=['event_id'=>$eventId,'name'=>self::string($r,'name'),'starts_at'=>$start,'ends_at'=>$end,'venue'=>self::string($r,'venue',2000,false)];}
            $db->table('biz_sessions')->where('event_id',$eventId)->delete();foreach($clean as$r)$db->table('biz_sessions')->insert($r);
            $db->table('biz_events')->where('id',$eventId)->update(['version'=>(int)$event['version']+1]);
            self::audit($db,$actor,'replace sessions','event',$eventId,['count'=>count($clean)]);return ['event_id'=>$eventId,'count'=>count($clean)];
        });
    }
    public static function albums(int $eventId,array $body,string $key): array
    {
        return self::write('albums:'.$eventId,$body,$key,'events','UPDATE',function($db,$actor)use($body,$eventId){
            $event=self::read('biz_events',$eventId);if((int)($body['version']??0)!==(int)$event['version'])throw new \RuntimeException('Event changed. Reload first.',409);$ids=$body['album_ids']??null;
            if(!is_array($ids)||!array_is_list($ids)||count($ids)>100)throw new \RuntimeException('Invalid album links.',422);
            $clean=[];foreach($ids as$id){if(!is_int($id)||$id<=0)throw new \RuntimeException('Invalid album ID.',422);self::read('albums',$id);$clean[$id]=$id;}
            $db->table('biz_album_links')->where('event_id',$eventId)->delete();foreach($clean as$id)$db->table('biz_album_links')->insert(['event_id'=>$eventId,'album_id'=>$id]);
            $db->table('biz_events')->where('id',$eventId)->update(['version'=>(int)$event['version']+1]);
            self::audit($db,$actor,'link albums','event',$eventId,['album_ids'=>array_values($clean)]);return ['event_id'=>$eventId,'album_ids'=>array_values($clean)];
        });
    }
}
