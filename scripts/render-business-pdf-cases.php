<?php
// Local-only fictional cases. Never connects to a staging/production database.
$workspaceRoot=dirname(__DIR__);
$phase=$argv[1]??'';
if(!in_array($phase,['before','after'],true))exit("Use before or after.\n");
require $workspaceRoot.'/backend/tests/security/bootstrap.php';
require $workspaceRoot.'/backend/tests/business/PdfCases.php';
PdfCases::installLogoFixture();
$renderer=\App\Libraries\Business\Pdf::class;
if($phase==='before'){
    $reference=$argv[2]??'';
    if(!preg_match('/^[a-f0-9]{7,40}$/D',$reference))throw new RuntimeException('Before rendering requires an explicit local baseline commit hash.');
    $pipes=[];$process=proc_open(['git','show',$reference.':backend/app/Libraries/Business/Pdf.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,$workspaceRoot);
    if(!is_resource($process))throw new RuntimeException('Cannot read the local baseline.');
    fclose($pipes[0]);$source=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    if(proc_close($process)!==0)throw new RuntimeException('Cannot read the local baseline commit.');
    $source=str_replace('final class Pdf','final class PdfBeforeReview',$source,$count);
    if($count!==1)throw new RuntimeException('Unexpected baseline class.');
    $baseline=WRITEPATH.'PdfBeforeReview.php';file_put_contents($baseline,$source);require $baseline;
    $renderer=\App\Libraries\Business\PdfBeforeReview::class;
}
$directory=$workspaceRoot.'/artifacts/pdf-layout/'.$phase;
if(!is_dir($directory)&&!mkdir($directory,0700,true))throw new RuntimeException('Review output unavailable.');
foreach(PdfCases::all()as$name=>$snapshot){
    $bytes=$renderer::render($snapshot,false);
    file_put_contents($directory.'/'.$name.'.pdf',$bytes);
    file_put_contents($directory.'/'.$name.'.html',$renderer::html($snapshot,false));
}
file_put_contents($directory.'/cases.json',json_encode(PdfCases::all(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo count(PdfCases::all()).' fictional PDF cases rendered into '.$directory.PHP_EOL;
