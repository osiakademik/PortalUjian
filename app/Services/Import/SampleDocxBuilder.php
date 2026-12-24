<?php

namespace App\Services\Import;

use App\Services\GraphGeneratorService;

/**
 * Generates a valid Word/Google-Docs-compatible .docx sample containing an embedded PNG graph.
 */
class SampleDocxBuilder
{
    public function __construct(
        private readonly GraphGeneratorService $graphs,
    ) {}

    public function build(): string
    {
        $png = $this->graphs->generateVelocityTimeGraph();
        $zip = new SimpleZipWriter;

        $zip->addFromString('[Content_Types].xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
    <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
    <Default Extension="xml" ContentType="application/xml"/>
    <Default Extension="png" ContentType="image/png"/>
    <Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>
</Types>
XML);

        $zip->addFromString('_rels/.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>
</Relationships>
XML);

        $zip->addFromString('word/_rels/document.xml.rels', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
    <Relationship Id="rIdImg1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/grafik-vt.png"/>
</Relationships>
XML);

        $zip->addFromString('word/media/grafik-vt.png', $png);

        $zip->addFromString('word/document.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"
            xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"
            xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"
            xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"
            xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">
    <w:body>
        <w:p><w:r><w:t>1. Perhatikan grafik kecepatan terhadap waktu v(t) di bawah ini. Berapakah jarak total yang ditempuh benda dari t = 0 hingga t = 8 detik?</w:t></w:r></w:p>
        <w:p>
            <w:r>
                <w:drawing>
                    <wp:inline>
                        <a:graphic>
                            <a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">
                                <pic:pic>
                                    <pic:blipFill>
                                        <a:blip r:embed="rIdImg1"/>
                                    </pic:blipFill>
                                </pic:pic>
                            </a:graphicData>
                        </a:graphic>
                    </wp:inline>
                </w:drawing>
            </w:r>
        </w:p>
        <w:p><w:r><w:t>A. 80 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>B. 100 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>C. 120 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>D. 160 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>Kunci: C</w:t></w:r></w:p>
        <w:p><w:r><w:t>2. Sebuah benda bergerak lurus beraturan dengan kecepatan tetap 15 m/s selama 6 detik. Jarak yang ditempuh benda adalah...</w:t></w:r></w:p>
        <w:p><w:r><w:t>A. 45 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>B. 60 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>C. 90 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>D. 120 m</w:t></w:r></w:p>
        <w:p><w:r><w:t>Kunci: C</w:t></w:r></w:p>
        <w:sectPr/>
    </w:body>
</w:document>
XML);

        return $zip->build();
    }
}
