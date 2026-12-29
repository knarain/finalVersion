<?php
namespace App\Libraries\Business;
final class Schema
{
    private static function table($forge, string $name, array $fields, array $unique=[], array $indexes=[]): void
    {
        $forge->addField(array_merge(['id'=>['type'=>'INT','auto_increment'=>true]],$fields));
        $relations=[
            'biz_events'=>[['client_id','biz_clients','id']], 'biz_sessions'=>[['event_id','biz_events','id']],
            'biz_album_links'=>[['event_id','biz_events','id'],['album_id','albums','id','CASCADE']],
            'biz_documents'=>[['event_id','biz_events','id']], 'biz_document_history'=>[['document_id','biz_documents','id']],
            'biz_payments'=>[['event_id','biz_events','id']], 'biz_allocations'=>[['payment_id','biz_payments','id'],['invoice_id','biz_documents','id']],
        ];
        foreach($relations[$name]??[] as $relation)$forge->addForeignKey($relation[0],$relation[1],$relation[2],'RESTRICT',$relation[3]??'RESTRICT');
        $forge->addKey('id',true);
        foreach ($unique as $keys) $forge->addUniqueKey($keys);
        foreach ($indexes as $keys) $forge->addKey($keys);
        $forge->createTable($name,false,db_connect()->DBDriver==='MySQLi'?['ENGINE'=>'InnoDB']:[]);
    }
    public static function stage1($forge): void
    {
        $text=['type'=>'LONGTEXT'];$int=['type'=>'INT'];$date=['type'=>'DATETIME'];$name=['type'=>'VARCHAR','constraint'=>255];
        self::table($forge,'biz_state',['lock_version'=>$int]);db_connect()->table('biz_state')->insert(['id'=>1,'lock_version'=>0]);
        self::table($forge,'biz_clients',['name'=>$name,'email'=>$name,'phone'=>$name,'address'=>$text,'version'=>$int,'created_at'=>$date,'updated_at'=>$date]);
        self::table($forge,'biz_events',['client_id'=>$int,'name'=>$name,'start_date'=>['type'=>'DATE','null'=>true],'venue'=>$text,'services_json'=>$text,'deliverables_json'=>$text,'schedule_json'=>$text,'terms'=>$text,'agreed_paise'=>['type'=>'BIGINT'],'version'=>$int,'created_at'=>$date,'updated_at'=>$date],[],[['client_id']]);
        self::table($forge,'biz_sessions',['event_id'=>$int,'name'=>$name,'starts_at'=>$date,'ends_at'=>$date,'venue'=>$text],[],[['event_id']]);
        self::table($forge,'biz_album_links',['event_id'=>$int,'album_id'=>$int],[['event_id','album_id']],[['album_id']]);
        self::table($forge,'biz_operations',['actor_id'=>$int,'operation'=>['type'=>'VARCHAR','constraint'=>60],'request_key'=>['type'=>'VARCHAR','constraint'=>80],'request_hash'=>['type'=>'VARCHAR','constraint'=>64],'result_json'=>$text,'created_at'=>$date],[['actor_id','operation','request_key']]);
        self::table($forge,'biz_audit',['actor_id'=>$int,'actor_name'=>['type'=>'VARCHAR','constraint'=>100],'action'=>['type'=>'VARCHAR','constraint'=>100],'entity_type'=>['type'=>'VARCHAR','constraint'=>40],'entity_id'=>$int,'details_json'=>$text,'created_at'=>$date],[],[['entity_type','entity_id']]);
        self::immutability('biz_audit');self::immutability('biz_operations');
        self::modules(['business-clients'=>'Clients','business-events'=>'Events','business-finance-read'=>'Payments and balances']);
    }
    public static function stage2($forge): void
    {
        $text=['type'=>'LONGTEXT'];$int=['type'=>'INT'];$date=['type'=>'DATETIME'];
        self::table($forge,'biz_settings',['data_json'=>$text,'version'=>$int]);
        db_connect()->table('biz_settings')->insert(['id'=>1,'version'=>1,'data_json'=>json_encode(['name'=>'Rashmi Photography','tagline'=>'Capturing Happiness...','website'=>'www.rashmiphotography.com','phone'=>'+91 97059 97571','address'=>'Badangpet, Hyderabad','terms'=>'','payment_details'=>'','payment_verified'=>false,'numbering_verified'=>false,'tax_mode'=>'unconfigured','invoice_type'=>'unconfigured','logo_id'=>null,'prefixes'=>['quote'=>'RP-Q','invoice'=>'RP-I','receipt'=>'RP-R']])]);
        self::table($forge,'biz_logos',['digest'=>['type'=>'VARCHAR','constraint'=>64],'mime'=>['type'=>'VARCHAR','constraint'=>40],'created_at'=>$date],[['digest']]);
        self::table($forge,'biz_sequences',['kind'=>['type'=>'VARCHAR','constraint'=>20],'next_value'=>$int],[['kind']]);
        foreach (['quote','invoice','receipt'] as $kind) db_connect()->table('biz_sequences')->insert(['kind'=>$kind,'next_value'=>1]);
        self::table($forge,'biz_documents',['kind'=>['type'=>'VARCHAR','constraint'=>20],'event_id'=>$int,'source_id'=>['type'=>'INT','null'=>true],'invoice_event_id'=>['type'=>'INT','null'=>true],'payment_receipt_id'=>['type'=>'INT','null'=>true],'version'=>$int,'status'=>['type'=>'VARCHAR','constraint'=>20],'number'=>['type'=>'VARCHAR','constraint'=>80,'null'=>true],'draft_json'=>$text,'snapshot_json'=>['type'=>'LONGTEXT','null'=>true],'pdf_b64'=>['type'=>'LONGTEXT','null'=>true],'total_paise'=>['type'=>'BIGINT'],'issued_at'=>['type'=>'DATETIME','null'=>true],'created_at'=>$date],[['number'],['invoice_event_id'],['payment_receipt_id']],[['event_id'],['source_id']]);
        self::table($forge,'biz_document_history',['document_id'=>$int,'action'=>['type'=>'VARCHAR','constraint'=>30],'actor_id'=>$int,'created_at'=>$date,'details_json'=>$text],[],[['document_id']]);
        self::immutability('biz_documents',true);self::immutability('biz_document_history');
        self::modules(['business-quotes'=>'Quotes','business-documents'=>'Business documents','business-settings'=>'Document settings','business-issue'=>'Issue financial documents']);
    }
    public static function stage3($forge): void
    {
        $int=['type'=>'INT'];$text=['type'=>'LONGTEXT'];$date=['type'=>'DATETIME'];
        self::table($forge,'biz_payments',['event_id'=>$int,'amount_paise'=>['type'=>'BIGINT'],'paid_on'=>['type'=>'DATE'],'method'=>['type'=>'VARCHAR','constraint'=>40],'reference'=>['type'=>'VARCHAR','constraint'=>120],'reference_key'=>['type'=>'VARCHAR','constraint'=>64,'null'=>true],'purpose'=>['type'=>'VARCHAR','constraint'=>30],'created_at'=>$date],[['reference_key']],[['event_id']]);
        self::table($forge,'biz_allocations',['payment_id'=>$int,'invoice_id'=>$int,'amount_paise'=>['type'=>'BIGINT'],'created_at'=>$date],[['payment_id','invoice_id']],[['invoice_id']]);
        self::immutability('biz_payments');
        self::modules(['business-payments'=>'Record payments']);
    }
    private static function immutability(string $table,bool $documents=false): void
    {
        $db=db_connect();
        foreach(['UPDATE','DELETE']as$operation){
            $condition=$documents?"OLD.status <> 'draft'":'1=1';
            if($documents&&$operation==='UPDATE'){
                $fields=['kind','event_id','source_id','invoice_event_id','payment_receipt_id','number','draft_json','snapshot_json','pdf_b64','total_paise','issued_at','version','created_at'];
                if($db->DBDriver==='MySQLi')$checks=array_map(fn($field)=>"NOT (NEW.$field <=> OLD.$field)",$fields);
                else $checks=array_map(fn($field)=>"NEW.$field IS NOT OLD.$field",$fields);
                $condition.=' AND ('.implode(' OR ',$checks)." OR NOT (NEW.status = OLD.status OR (OLD.kind = 'quote' AND OLD.status = 'issued' AND NEW.status = 'accepted')))";
            }
            $name='guard_'.$table.'_'.strtolower($operation);
            if($db->DBDriver==='MySQLi')$sql="CREATE TRIGGER $name BEFORE $operation ON $table FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Immutable business record'; END IF; END";
            elseif($db->DBDriver==='SQLite3')$sql="CREATE TRIGGER $name BEFORE $operation ON $table WHEN $condition BEGIN SELECT RAISE(ABORT, 'Immutable business record'); END";
            else throw new \RuntimeException('Unsupported business database driver.');
            if(!$db->query($sql))throw new \RuntimeException('Business immutability trigger could not be installed.');
        }
    }
    private static function modules(array $names): void
    {
        $db=db_connect();$sort=80;
        foreach ($names as $slug=>$name) {
            if ($db->table('modules')->where('slug',$slug)->countAllResults()) throw new \RuntimeException('Business capability already exists; review schema drift.');
            $urls=['business-clients'=>'/admin/clients','business-events'=>'/admin/events','business-documents'=>'/admin/business-documents','business-settings'=>'/admin/settings/business-documents','business-finance-read'=>'/admin/payments'];
            $db->table('modules')->insert(['name'=>$name,'slug'=>$slug,'parent_id'=>null,'is_sub_module'=>0,'icon'=>'Folder','url'=>$urls[$slug]??'','order'=>$sort++]);
        }
        // No permission grants: existing roles receive no new privileges automatically.
    }
}
