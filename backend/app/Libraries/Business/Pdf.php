<?php
namespace App\Libraries\Business;
use Dompdf\{Dompdf,Options};
final class Pdf
{
    public static function html(array $s,bool $draft=false): string
    {
        $e=fn($v)=>htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $b=$s['business'];$client=$s['client'];$event=$s['event'];$package=$s['package'];
        $title=$s['kind']==='quote'?'Photography quote':($s['kind']==='receipt'?'Payment receipt':($b['invoice_type']==='commercial_non_tax'?'Commercial invoice':'Invoice draft'));
        $logo=Documents::logoData($b['logo_id']?(int)$b['logo_id']:null);$image='';
        if($logo){
            $dimensions=getimagesizefromstring(base64_decode(substr($logo,strpos($logo,',')+1),true));
            if(!$dimensions)throw new \RuntimeException('Saved logo cannot be decoded.',503);
            $scale=min(84/$dimensions[0],48/$dimensions[1]);
            $image='<img class="logo" width="'.round($dimensions[0]*$scale).'" height="'.round($dimensions[1]*$scale).'" src="'.$logo.'" alt="Business logo">';
        }
        $style=file_get_contents(APPPATH.'Resources/business-documents/document.css');
        if($style===false)throw new \RuntimeException('Business document stylesheet unavailable.',503);
        $html='<!doctype html><html lang="en-IN"><head><meta charset="utf-8"><meta name="description" content="Private business document"><title>'.$e($title).'</title><style>'.$style.'</style></head><body class="document-'.$e($s['kind']).'"><header><table class="letterhead"><tr><td class="brand-cell"><p class="brand">'.$e($b['name']).'</p><p class="tagline">'.$e($b['tagline']).'</p></td><td class="contact-cell">'.$image.'<p class="contact">'.$e($b['address']).'<br>'.$e($b['phone']).'<br>'.$e($b['website']).'</p></td></tr></table></header>';
        $numberLabel=$s['kind']==='receipt'?'Receipt number':($s['kind']==='quote'?'Quote number':'Invoice number');
        $date=substr($s['issued_at']??'',0,10);
        $html.='<section class="document-heading keep"><h1>'.$e($title).'</h1>';
        if($draft)$html.='<p class="notice">Draft. Not issued.</p>';
        $html.='<table class="document-meta"><tr><td><p class="label">'.$numberLabel.'</p><p>'.$e($s['number']).'</p></td><td><p class="label">'.($s['kind']==='receipt'?'Receipt date':'Issue date').'</p><p>'.$e($date!==''?$date:'Not issued').'</p></td></tr></table></section>';
        $total='<section class="total keep"><p class="label">'.($s['kind']==='receipt'?'Amount received':'Total package amount').'</p><strong>INR '.self::amount((int)$s['total_paise']).'</strong></section>';
        // Receipt essentials are first, before any potentially long address or notes.
        if($s['kind']==='receipt'){
            $p=$s['payment'];$html.='<section class="receipt-essentials keep">'.$total.'<table class="payment-meta"><tr><td><p class="label">Payment date</p><p>'.$e($p['paid_on']).'</p></td><td><p class="label">Payment method</p><p>'.$e(ucfirst(str_replace('_',' ',$p['method']))).'</p></td><td><p class="label">Purpose</p><p>'.$e(ucfirst($p['purpose'])).'</p></td></tr></table>';
            if(trim($p['reference']??'')!=='')$html.='<p class="reference"><span class="label">Reference</span><br>'.$e($p['reference']).'</p>';
            $html.='</section>';
        }
        $clientHtml='<div class="party"><h2>Prepared for</h2><p class="client-name">'.$e($client['name']).'</p>';
        foreach(['address','email','phone']as$field)if(trim($client[$field]??'')!=='')$clientHtml.='<p>'.$e($client[$field]).'</p>';
        $clientHtml.='</div>';
        $eventHtml='<div class="party"><h2>Event</h2>';
        foreach(['name','start_date','venue']as$field)if(trim($event[$field]??'')!=='')$eventHtml.='<p>'.$e($event[$field]).'</p>';
        $eventHtml.='</div>';
        // Dompdf cannot paginate a table cell. Exceptionally long details use breakable blocks.
        $detailsLength=mb_strlen(implode(' ',array_values($client)).' '.implode(' ',array_values($event)));
        $html.=$detailsLength<=650?'<table class="parties keep"><tr><td>'.$clientHtml.'</td><td>'.$eventHtml.'</td></tr></table>':'<section class="parties-stacked">'.$clientHtml.$eventHtml.'</section>';
        if($s['kind']!=='receipt'){
            $groups=[];$compact=true;
            foreach(['services'=>'Included services','deliverables'=>'Deliverables']as$key=>$label){
                if(!$package[$key])continue;
                $keep=count($package[$key])<=10&&mb_strlen(implode(' ',$package[$key]))<=850;$compact=$compact&&$keep;
                $group='<section class="inclusions'.($keep?' keep':'').'"><h2>'.$label.'</h2>';
                if($key==='services'&&$keep&&count($package[$key])>=6){
                    $columns=array_chunk($package[$key],(int)ceil(count($package[$key])/2));$group.='<table class="service-list"><tr>';
                    foreach($columns as$column){$group.='<td><ul>';foreach($column as$item)$group.='<li>'.$e($item).'</li>';$group.='</ul></td>';}
                    $group.='</tr></table>';
                }else{$group.='<ul>';foreach($package[$key]as$item)$group.='<li>'.$e($item).'</li>';$group.='</ul>';}
                $groups[]=$group.'</section>';
            }
            $html.=$compact&&count($groups)===2?'<table class="inclusion-columns keep"><tr><td>'.$groups[0].'</td><td>'.$groups[1].'</td></tr></table>':implode('',$groups);
            if($s['sessions']){$html.='<section class="sessions"><h2>Event sessions</h2>';foreach($s['sessions']as$row)$html.='<p class="row">'.$e($row['name']).' &mdash; '.$e($row['starts_at']).' to '.$e($row['ends_at']).'<br>'.$e($row['venue']).'</p>';$html.='</section>';}
            $html.=$total;
        }
        // Quote schedules intentionally show milestones and dates, never service pricing.
        if($s['kind']==='quote'&&!empty($package['schedule'])){$html.='<section class="milestones"><h2>Payment milestones</h2>';foreach($package['schedule'] as$row)$html.='<p class="row">'.$e($row['label']).' &mdash; '.$e($row['due_on']).'</p>';$html.='</section>';}
        if($s['kind']==='invoice')$html.='<p>Balance at issue: INR '.self::amount((int)$s['balance_at_issue_paise']).'. Subsequent payment allocations are maintained in the private ledger.</p>';
        if(trim($package['terms'])!==''){
            $long=mb_strlen($package['terms'])>1500;$html.='<section class="terms-section'.($long?' continuation':' keep').'"><h2>Agreed terms</h2>';
            foreach(preg_split('/\R\s*\R/u',trim($package['terms']))as$paragraph)$html.='<p class="terms">'.$e($paragraph).'</p>';
            $html.='</section>';
        }
        if($b['payment_verified']&&trim($b['payment_details'])!=='')$html.='<section class="payment-details"><h2>Payment details</h2><p class="terms">'.$e($b['payment_details']).'</p></section>';
        $note=$s['kind']==='invoice'?'Commercial invoice, not a tax invoice. No GST calculation is included.':($s['kind']==='receipt'?'Acknowledgement of the payment recorded above. This is not a tax invoice.':'');
        return $html.($note!==''?'<p class="footer">'.$e($note).'</p>':'').'</body></html>';
    }
    private static function amount(int $paise): string {return number_format(intdiv($paise,100),0,'.',',').'.'.str_pad((string)($paise%100),2,'0',STR_PAD_LEFT);}
    public static function render(array $snapshot,bool $draft): string
    {
        if(!class_exists(Dompdf::class))throw new \RuntimeException('PDF dependency is not installed.',503);
        $cache=WRITEPATH.'business-pdf-cache/';if(!is_dir($cache)&&!mkdir($cache,0700,true))throw new \RuntimeException('PDF cache unavailable.',503);
        // Dompdf Text::get_margin_height multiplies CSS leading by font height / size.
        // Manrope's 2732/2000 em metrics otherwise turn 14pt leading into ~21pt at
        // Dompdf's default 1.1 ratio. Calibrate line boxes, without scaling glyphs.
        $options=new Options();$options->setFontHeightRatio(0.8);$options->setIsRemoteEnabled(false);$options->setIsPhpEnabled(false);$options->setIsJavascriptEnabled(false);$options->setFontCache($cache);$options->setTempDir($cache);$options->setFontDir($cache);$options->setChroot([APPPATH.'Resources/business-fonts',WRITEPATH.'business-logos']);
        $pdf=new Dompdf($options);
        foreach ([['DocumentBody','normal','Manrope-Regular.ttf'],['DocumentBody','600','Manrope-Semibold.ttf'],['DocumentDisplay','normal','Cormorant-Regular.ttf']] as [$family,$weight,$file]) {
            $path=realpath(APPPATH.'Resources/business-fonts/'.$file);
            if (!$path || !$pdf->getFontMetrics()->registerFont(['family'=>$family,'weight'=>$weight,'style'=>'normal'],$path)) {
                throw new \RuntimeException('Business document font unavailable.',503);
            }
        }
        $html=self::html($snapshot,$draft);
        // Resolve tokens only inside CSS. Literal client/service text must not be changed.
        $html=preg_replace_callback('#<style>(.*?)</style>#s',static function($match){
            $style=$match[1];return '<style>'.preg_replace_callback('/var\((--doc-[a-z-]+)\)/',static function($token)use($style){
                if(!preg_match('/'.preg_quote($token[1],'/').'\s*:\s*([^;}]+)/',$style,$value))throw new \RuntimeException('Document style token missing.',503);
                return trim($value[1]);
            },$style).'</style>';
        },$html);
        $pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4','portrait');$pdf->render();
        $font=$pdf->getFontMetrics()->getFont('DocumentBody','normal');
        $identity=($snapshot['kind']==='receipt'?'Payment receipt':($snapshot['kind']==='quote'?'Photography quote':'Invoice')).' '.$snapshot['number'];
        if(!preg_match('/--doc-muted\s*:\s*(#[a-fA-F0-9]{6})/',$html,$color))throw new \RuntimeException('Document footer color unavailable.',503);
        $muted=self::rgb($color[1]);
        $pdf->getCanvas()->page_script(static function($page,$pages,$canvas,$metrics)use($font,$identity,$muted){
            $width=$canvas->get_width();$height=$canvas->get_height();$margin=16*72/25.4;
            if($page>1)$canvas->text($margin,20,$identity.' - Continued',$font,8.5,$muted);
            $label='Page '.$page.' of '.$pages;
            $canvas->text($width-$margin-$metrics->getTextWidth($label,$font,8.5),$height-32,$label,$font,8.5,$muted);
        });
        $bytes=$pdf->output();unset($pdf);gc_collect_cycles();
        if(!str_starts_with($bytes,'%PDF-')||strlen($bytes)>8000000)throw new \RuntimeException('Could not generate document.',503);return $bytes;
    }
    private static function rgb(string $hex): array {return array_map(fn($offset)=>hexdec(substr($hex,$offset,2))/255,[1,3,5]);}
}
