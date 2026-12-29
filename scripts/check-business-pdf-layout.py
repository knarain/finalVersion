"""Inspect actual local Dompdf PDFs using a temporary PyMuPDF review dependency.

Run both PHP render phases first. No hosted records or application dependencies.
"""
from pathlib import Path
import json
import re
import sys

try:
    import pymupdf as pdf
    if not hasattr(pdf, "open"):
        raise ImportError("PyMuPDF is not readable in this process")
except ImportError as error:
    raise SystemExit("Install a local review copy of PyMuPDF and set PYTHONPATH to it: " + str(error))

root = Path(__file__).resolve().parent.parent / "artifacts" / "pdf-layout"
cases = json.loads((root / "after" / "cases.json").read_text())
baseline_cases = json.loads((root / "before" / "cases.json").read_text())
assert cases == baseline_cases, "Before/after snapshots must be identical"
expected_continuations = {"quote-continuation": 3, "receipt-continuation": 2, "quote-service-continuation": 2}
report = {}
for name, snapshot in cases.items():
    before = pdf.open(root / "before" / (name + ".pdf"))
    after = pdf.open(root / "after" / (name + ".pdf"))
    expected = expected_continuations.get(name, 1)
    assert len(after) == expected, (name, "page count", len(after), expected)
    text = "\n".join(page.get_text() for page in after)
    normalized = " ".join(text.split())
    assert text.count("INR ") == 1, (name, "must have exactly one amount")
    assert "Tax treatment is pending" not in text, (name, "internal configuration exposed")
    for index, page in enumerate(after):
        assert abs(page.rect.width - 595.28) < 1 and abs(page.rect.height - 841.89) < 1, (name, "A4 size")
        assert len(page.get_text().strip()) > 40, (name, "blank continuation")
        if index:
            assert "Continued" in page.get_text(), (name, "missing continuation label")
        assert f"Page {index+1} of {len(after)}" in page.get_text(), (name, "missing folio")
        for block in page.get_text("dict")["blocks"]:
            for line in block.get("lines", []):
                for span in line["spans"]:
                    x0, y0, x1, y1 = span["bbox"]
                    assert x0 >= 44 and x1 <= page.rect.width - 44, (name, "text outside horizontal print margin", span["text"])
                    assert y0 >= 12 and y1 <= page.rect.height - 14, (name, "clipped text", span["text"])
    for field in [snapshot["client"]["name"], snapshot["client"]["address"], snapshot["event"]["name"]]:
        # A long unbroken name may wrap inside a word; ignore layout whitespace.
        assert re.sub(r"\s+", "", field) in re.sub(r"\s+", "", text), (name, "missing client/event text")
    if snapshot["kind"] == "receipt":
        first = after[0]
        assert snapshot["number"] in first.get_text() and snapshot["payment"]["paid_on"] in first.get_text(), (name, "receipt identity split")
        assert snapshot["issued_at"][:10] in first.get_text(), (name, "receipt issue date lost")
        spans = [span for block in first.get_text("dict")["blocks"] for line in block.get("lines", []) for span in line["spans"] if "INR " in span["text"]]
        assert len(spans) == 1 and spans[0]["size"] >= 30 and spans[0]["bbox"][1] < 300, (name, "receipt amount not prominent on page 1")
        if not snapshot["payment"]["reference"]:
            assert "Reference" not in text, (name, "empty optional reference")
        assert "Balance" not in text, (name, "unverified receipt balance")
    else:
        for item in snapshot["package"]["services"] + snapshot["package"]["deliverables"]:
            assert " ".join(item.split()) in normalized, (name, "missing service/deliverable", item)
        if len(snapshot["package"]["services"]) <= 10 and "service-continuation" not in name:
            service_pages = {index for item in snapshot["package"]["services"] for index, page in enumerate(after) if " ".join(item.split()) in " ".join(page.get_text().split())}
            assert len(service_pages) == 1, (name, "short service list split")
        assert "GST" not in text and "configuration" not in text, (name, "internal tax message")
    if not snapshot["package"]["terms"].strip():
        assert "Agreed terms" not in text, (name, "empty terms section")
    if name == "quote-continuation":
        assert normalized.count("Please retain this quotation") == 18, "Long terms were lost"
    report[name] = {"before": len(before), "after": len(after), "amount_pages": [i+1 for i, page in enumerate(after) if "INR " in page.get_text()]}

screenshots = ["quote-short-minimal-1", "quote-long-full-10", "receipt-short-minimal", "receipt-long-full", "quote-with-logo", "receipt-with-logo", "quote-continuation", "receipt-continuation", "quote-service-continuation"]
for phase in ["before", "after"]:
    for name in screenshots:
        document = pdf.open(root / phase / (name + ".pdf"))
        for index, page in enumerate(document):
            page.get_pixmap(matrix=pdf.Matrix(1.3, 1.3)).save(str(root / phase / (name + f"-page-{index+1}.png")))
(root / "page-counts.json").write_text(json.dumps(report, indent=2) + "\n")
normal = sum(name not in expected_continuations for name in cases)
print(f"PASS: {len(cases)} identical before/after snapshots; {normal} normal cases each one A4 page.")
print("PASS: continuation page counts, receipt amount on page 1, unpriced quote, retained text, optional fields, print bounds and short-list grouping.")
for name in screenshots:
    print(name + ": " + str(report[name]["before"]) + " -> " + str(report[name]["after"]) + " pages")
