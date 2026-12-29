<?php
namespace App\Libraries\Business;
use Dompdf\{Dompdf,Options};
final class Pdf
{
    private const COLORS=['paper'=>'#fffefb','ink'=>'#24231f','muted'=>'#565149','rule'=>'#b9ac94','accent'=>'#6f5733'];
    public static function html(array $s,bool $draft=false): string
    {
        $e=fn($v)=>htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $b=$s['business'];$client=$s['client'];$event=$s['event'];$package=$s['package'];
        $title=$s['kind']==='quote'?'Photography quote':($s['kind']==='receipt'?'Payment receipt':($b['invoice_type']==='commercial_non_tax'?'Commercial invoice':'Invoice draft'));
        $logo=Documents::logoData($b['logo_id']?(int)$b['logo_id']:null);$image=$logo?'<img class="logo" width="96" height="64" src="'.$logo.'" alt="Business logo">':'';
        $fontDir=str_replace('\\','/',realpath(APPPATH.'Resources/business-fonts'));
        $fontDir=(str_starts_with($fontDir,'/')?'':'/').$fontDir;
        $style=':root{';foreach(self::COLORS as$name=>$value)$style.='--doc-'.$name.':'.$value.';';$style.='}';
        $style.="@font-face{font-family:DocumentBody;src:url('file://$fontDir/Manrope-Regular.ttf')}@font-face{font-family:DocumentBody;src:url('file://$fontDir/Manrope-Semibold.ttf');font-weight:600}@font-face{font-family:DocumentDisplay;src:url('file://$fontDir/Cormorant-Regular.ttf')}";
        $style.='@page{size:A4;margin:18mm}body{font-family:DocumentBody,DejaVu Sans,sans-serif;font-size:10pt;line-height:1.6;color:var(--doc-ink);background:var(--doc-paper)}header{border-bottom:1px solid var(--doc-accent);padding-bottom:16pt;margin-bottom:24pt}h1,h2,h3{font-family:DocumentDisplay,DejaVu Serif,serif;font-weight:400;overflow-wrap:break-word;min-width:0}h1{font-size:28pt;margin:0 0 12pt}h2{font-size:22pt;margin:20pt 0 8pt}h3{font-size:16pt;margin:16pt 0 8pt}p{margin:0 0 8pt}.brand{font-family:DocumentDisplay,DejaVu Serif,serif;font-size:28pt;margin:0}.logo{float:right;object-fit:contain}.contact{color:var(--doc-muted);font-size:9pt}.meta{width:100%;border-collapse:collapse;margin:20pt 0}.meta td{width:50%;vertical-align:top;padding:0 14pt 0 0}ul{padding-left:16pt}li{padding-bottom:4pt}.total{border-top:1px solid var(--doc-rule);margin-top:24pt;padding:18pt 0;page-break-inside:avoid}.total strong{display:block;font-size:26pt;font-weight:600;color:var(--doc-accent);font-variant-numeric:tabular-nums}.terms{white-space:pre-wrap}.footer{border-top:1px solid var(--doc-rule);margin-top:24pt;padding-top:12pt;color:var(--doc-muted);font-size:9pt}.notice{font-weight:600}.row{page-break-inside:avoid}';
        $html='<!doctype html><html lang="en-IN"><head><meta charset="utf-8"><meta name="description" content="Private business document"><title>'.$e($title).'</title><style>'.$style.'</style></head><body><header>'.$image.'<p class="brand">'.$e($b['name']).'</p><p>'.$e($b['tagline']).'</p><p class="contact">'.$e($b['address']).'<br>'.$e($b['phone']).'<br>'.$e($b['website']).'</p></header>';
        if($draft)$html.='<p class="notice">Draft. Not issued.</p>';
        $html.='<h1>'.$e($title).'</h1><p>'.$e($s['number']).($s['issued_at']?' | '.$e(substr($s['issued_at'],0,10)):'').'</p><table class="meta"><tr><td><h3>Prepared for</h3><p>'.$e($client['name']).'<br>'.$e($client['address']).'<br>'.$e($client['email']).'<br>'.$e($client['phone']).'</p></td><td><h3>Event</h3><p>'.$e($event['name']).'<br>'.$e($event['start_date']).'<br>'.$e($event['venue']).'</p></td></tr></table>';
        if($s['kind']!=='receipt'){
            foreach(['services'=>'Included services','deliverables'=>'Deliverables'] as$key=>$label){if(!$package[$key])continue;$html.='<h2>'.$label.'</h2><ul>';foreach($package[$key]as$item)$html.='<li>'.$e($item).'</li>';$html.='</ul>';}
            if($s['sessions']){$html.='<h2>Event sessions</h2>';foreach($s['sessions']as$row)$html.='<p class="row">'.$e($row['name']).'<br>'.$e($row['starts_at']).' to '.$e($row['ends_at']).'<br>'.$e($row['venue']).'</p>';}
        }else{$p=$s['payment'];$html.='<p>Payment date: '.$e($p['paid_on']).'<br>Method: '.$e(str_replace('_',' ',$p['method'])).'<br>Reference: '.$e($p['reference']).'<br>Purpose: '.$e($p['purpose']).'</p>';}
        $label=$s['kind']==='receipt'?'Amount received':'Total package amount';
        $html.='<section class="total"><p>'.$label.'</p><strong>INR '.self::amount((int)$s['total_paise']).'</strong></section>';
        // Quote schedules intentionally show milestones and dates, never service pricing.
        if($s['kind']==='quote'&&!empty($package['schedule'])){$html.='<h2>Payment milestones</h2>';foreach($package['schedule'] as$row)$html.='<p>'.$e($row['label']).' | '.$e($row['due_on']).'</p>';}
        if($s['kind']==='invoice')$html.='<p>Balance at issue: INR '.self::amount((int)$s['balance_at_issue_paise']).'. Subsequent payment allocations are maintained in the private ledger.</p>';
        if($package['terms']!=='')$html.='<h2>Agreed terms</h2><p class="terms">'.$e($package['terms']).'</p>';
        if($b['payment_verified']&&$b['payment_details']!=='')$html.='<h2>Payment details</h2><p class="terms">'.$e($b['payment_details']).'</p>';
        $note=$s['kind']==='invoice'?'Commercial invoice, not a tax invoice. No GST calculation is included.':($s['kind']==='receipt'?'Acknowledgement of the payment recorded above. This is not a tax invoice.':($b['tax_mode']==='unconfigured'?'Tax treatment is pending verified business details.':'No GST calculation is included.'));
        return $html.'<p class="footer">'.$e($note).'</p></body></html>';
    }
    private static function amount(int $paise): string {return number_format(intdiv($paise,100),0,'.',',').'.'.str_pad((string)($paise%100),2,'0',STR_PAD_LEFT);}
    public static function render(array $snapshot,bool $draft): string
    {
        if(!class_exists(Dompdf::class))throw new \RuntimeException('PDF dependency is not installed.',503);
        $cache=WRITEPATH.'business-pdf-cache/';if(!is_dir($cache)&&!mkdir($cache,0700,true))throw new \RuntimeException('PDF cache unavailable.',503);
        $options=new Options();$options->setIsRemoteEnabled(false);$options->setIsPhpEnabled(false);$options->setIsJavascriptEnabled(false);$options->setFontCache($cache);$options->setTempDir($cache);$options->setFontDir($cache);$options->setChroot([APPPATH.'Resources/business-fonts',WRITEPATH.'business-logos']);
        $pdf=new Dompdf($options);
        foreach ([['DocumentBody','normal','Manrope-Regular.ttf'],['DocumentBody','600','Manrope-Semibold.ttf'],['DocumentDisplay','normal','Cormorant-Regular.ttf']] as [$family,$weight,$file]) {
            $path=realpath(APPPATH.'Resources/business-fonts/'.$file);
            if (!$path || !$pdf->getFontMetrics()->registerFont(['family'=>$family,'weight'=>$weight,'style'=>'normal'],$path)) {
                throw new \RuntimeException('Business document font unavailable.',503);
            }
        }
        $html=self::html($snapshot,$draft);
        // Dompdf CSS 2.1 does not implement custom properties. Resolve our fixed palette only.
        foreach(self::COLORS as$key=>$value)$html=str_replace('var(--doc-'.$key.')',$value,$html);
        $pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','portrait');$pdf->render();$bytes=$pdf->output();unset($pdf);gc_collect_cycles();
        if(!str_starts_with($bytes,'%PDF-')||strlen($bytes)>8000000)throw new \RuntimeException('Could not generate document.',503);return $bytes;
    }
}
