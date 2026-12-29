<?php
/** Fictional, database-free snapshots for PDF regression tests and visual review. */
final class PdfCases
{
    public static function snapshot(string $kind='quote',int $services=3,bool $longAddress=false,bool $optional=false): array
    {
        $names=['Wedding photography','Engagement photography','Candid event coverage','Traditional photography','Live streaming','Ceremony photography','Reception photography','Portrait session','Family photographs','Event highlights'];
        return [
            'schema'=>1,'kind'=>$kind,'number'=>$kind==='receipt'?'EXAMPLE-R-2026-000042':'EXAMPLE-Q-2026-000042',
            'issued_at'=>'2026-12-29 10:30:00','settings_version'=>1,
            'business'=>['name'=>'Rashmi Photography','tagline'=>'Capturing Happiness...','address'=>'Badangpet, Hyderabad','phone'=>'+91 97059 97571','website'=>'www.rashmiphotography.com','logo_id'=>null,'invoice_type'=>'unconfigured','tax_mode'=>'unconfigured','payment_verified'=>false,'payment_details'=>''],
            'client'=>['id'=>1,'name'=>'Example client','address'=>$longAddress?'Apartment 1204, Example Residency, Building C, Example Avenue, Near Example Community Centre, Badangpet, Hyderabad, Telangana, India, 500058. Correspondence: Example Business Centre, Second Floor, Example Road, Hyderabad, Telangana.':'Badangpet, Hyderabad','email'=>$optional?'client@example.test':'','phone'=>$optional?'+91 90000 00000':''],
            'event'=>['id'=>1,'name'=>'Example wedding celebration','start_date'=>'2027-02-14','venue'=>$optional?'Example convention centre, Badangpet, Hyderabad':'Example venue'],
            'sessions'=>$optional?[['name'=>'Ceremony','starts_at'=>'2027-02-14 09:00:00','ends_at'=>'2027-02-14 12:00:00','venue'=>'Example venue']]:[],
            'package'=>['services'=>array_slice($names,0,$services),'deliverables'=>['Edited digital photographs','Private online gallery','High-resolution downloads'], 'terms'=>$optional?'Dates are reserved after the agreed advance. Final delivery follows the agreed selection and editing schedule.':'', 'schedule'=>$optional?[['label'=>'Advance to reserve the date','due_on'=>'2027-01-15','amount_paise'=>2500000]]:[]],
            'total_paise'=>$kind==='receipt'?2500000:12500000,'balance_at_issue_paise'=>12500000,
            'payment'=>['id'=>1,'paid_on'=>'2026-12-28','method'=>$optional?'bank_transfer':'cash','reference'=>$optional?'EXAMPLE-TRANSFER-0042':'','purpose'=>'advance'],
        ];
    }
    public static function all(): array
    {
        $cases=[];
        foreach([false,true]as$long)foreach([false,true]as$optional){
            foreach(range(1,10)as$count)$cases['quote-'.($long?'long':'short').'-'.($optional?'full':'minimal').'-'.$count]=self::snapshot('quote',$count,$long,$optional);
            $cases['receipt-'.($long?'long':'short').'-'.($optional?'full':'minimal')]=self::snapshot('receipt',0,$long,$optional);
        }
        $long=self::snapshot('quote',10,true,true);
        $long['package']['terms']=implode("\n\n",array_fill(0,18,'Example extended terms: coverage timings, access arrangements, image selection, editing milestones and delivery dates are agreed in writing. Please retain this quotation with the confirmation of the services selected for this event.'));
        $cases['quote-continuation']=$long;
        $receipt=self::snapshot('receipt',0,true,true);
        $receipt['client']['address']=str_repeat('Example correspondence address, Example Road, Hyderabad, Telangana. ',30);
        $cases['receipt-continuation']=$receipt;
        $unicode=self::snapshot();$unicode['client']['name']='Example & family <not markup> var(--doc-accent)';$unicode['package']['services']=['Engagement photography','Live streaming'];
        $cases['quote-escaped']=$unicode;
        $unbroken=self::snapshot();$unbroken['client']['name']=str_repeat('Example',25);
        $cases['quote-unbroken-name']=$unbroken;
        $extended=self::snapshot('quote',10,true,false);
        $extended['package']['services']=array_map(fn($n)=>'Service '.$n.': '.str_repeat('Example event coverage with agreed preparation and delivery arrangements. ',5),range(1,10));
        $cases['quote-service-continuation']=$extended;
        foreach(['quote','receipt']as$kind){$withLogo=self::snapshot($kind,10,true,true);$withLogo['business']['logo_id']=7;$cases[$kind.'-with-logo']=$withLogo;}
        return $cases;
    }
    public static function installLogoFixture(): void
    {
        config('Database')->tests=array_replace(config('Database')->tests,['database'=>':memory:','DBDriver'=>'SQLite3','DBPrefix'=>'','DBDebug'=>true]);
        $db=\Config\Database::connect('tests',false);
        if($db->DBDriver!=='SQLite3'||$db->database!==':memory:')throw new RuntimeException('PDF fixtures require isolated SQLite memory storage.');
        $db->query('CREATE TABLE biz_logos (id INTEGER PRIMARY KEY, digest TEXT, mime TEXT, created_at TEXT)');
        $image=imagecreatetruecolor(300,100);imagefill($image,0,0,imagecolorallocate($image,248,245,239));
        imagestring($image,5,85,40,'EXAMPLE LOGO',imagecolorallocate($image,36,35,31));ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
        $digest=hash('sha256',$bytes);$dir=WRITEPATH.'business-logos/';if(!is_dir($dir))mkdir($dir,0700,true);
        file_put_contents($dir.$digest.'.png',$bytes);
        $db->table('biz_logos')->insert(['id'=>7,'digest'=>$digest,'mime'=>'image/png','created_at'=>'2026-12-29 10:30:00']);
    }
}
