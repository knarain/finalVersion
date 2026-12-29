<?php
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Libraries\Business\{Pdf,Records};
require_once __DIR__.'/PdfCases.php';

final class PdfLayoutTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PdfCases::installLogoFixture();
    }
    public static function normalCases(): array
    {
        $out=[];foreach(PdfCases::all()as$name=>$snapshot)if(!str_contains($name,'continuation'))$out[$name]=[$snapshot];return $out;
    }
    private function pages(string $bytes): int
    {
        // Dompdf emits one uncompressed Page dictionary per page. The independent
        // PDF inspection script additionally checks page trees, text and coordinates.
        return preg_match_all('#/Type\s*/Page\b#',$bytes);
    }
    #[DataProvider('normalCases')]
    public function testNormalDocumentsUseOneA4PageWithoutChangingSnapshot(array $snapshot): void
    {
        $before=$snapshot;$html=Pdf::html($snapshot);$bytes=Pdf::render($snapshot,false);
        $this->assertSame(1,$this->pages($bytes));$this->assertSame($before,$snapshot);
        $this->assertStringStartsWith('%PDF-',$bytes);
        $this->assertSame(1,substr_count($html,'INR '));
        $this->assertStringNotContainsString('Tax treatment is pending',$html);
        $this->assertStringNotContainsString('Internal cost',$html);
        $this->assertStringContainsString('class="total keep"',$html);
    }
    public function testLongContentContinuesWithoutDroppingTheReceiptAmount(): void
    {
        foreach(['quote-continuation'=>3,'receipt-continuation'=>2,'quote-service-continuation'=>2]as$name=>$expected){
            $snapshot=PdfCases::all()[$name];$html=Pdf::html($snapshot);$bytes=Pdf::render($snapshot,false);
            $this->assertSame($expected,$this->pages($bytes),$name);
            if($snapshot['kind']==='receipt')$this->assertLessThan(strpos($html,'class="parties-stacked"'),strpos($html,'Amount received'));
        }
    }
    public function testOptionalFieldsAndReceiptIdentityAreNotGluedTogether(): void
    {
        $snapshot=PdfCases::snapshot('receipt');$snapshot['package']['terms']=" \n\t";
        $html=Pdf::html($snapshot);
        foreach(['Reference','Agreed terms','Balance','Tax treatment']as$absent)$this->assertStringNotContainsString($absent,$html);
        $this->assertStringContainsString('Receipt number</p>',$html);$this->assertStringContainsString('Receipt date</p>',$html);$this->assertStringContainsString('Payment date</p>',$html);
        $this->assertStringNotContainsString($snapshot['number'].' |',$html);
        $this->assertLessThan(strpos($html,'Prepared for'),strpos($html,'Amount received'));
        $snapshot['payment']['reference']='EXAMPLE-REFERENCE';$this->assertStringContainsString('EXAMPLE-REFERENCE',Pdf::html($snapshot));
    }
    public function testKnownLabelCorrectionsOnlyApplyToNewListSaves(): void
    {
        $this->assertSame(['Engagement photography','Live Streaming'],Records::list(['Enagement photography','Live Steaming']));
        $this->assertSame(['Enagementish'],Records::list(['Enagementish']));
        $old=PdfCases::snapshot();$old['package']['services']=['Enagement photography','Live Steaming'];
        $html=Pdf::html($old);$this->assertStringContainsString('Enagement photography',$html);$this->assertStringContainsString('Live Steaming',$html);
        $this->assertSame(['Enagement photography','Live Steaming'],$old['package']['services']);
    }
}
