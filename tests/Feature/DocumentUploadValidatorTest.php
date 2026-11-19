<?php

namespace Tests\Feature;

use App\Services\DocumentUploadValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentUploadValidatorTest extends TestCase
{
    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB1sAAAAASUVORK5CYII=');
    }

    private function rejects(mixed $file): void
    {
        try {
            app(DocumentUploadValidator::class)->validate($file);
            $this->fail('Debe rechazar el archivo.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('file', $error->errors());
        }
    }

    public function test_png_metadata_is_calculated_from_real_file_without_modifying_it(): void
    {
        $content = $this->png();
        $file = UploadedFile::fake()->createWithContent('Planilla QA.png', $content);
        $metadata = app(DocumentUploadValidator::class)->validate($file);
        $this->assertSame('image/png', $metadata['mime']);
        $this->assertSame('png', $metadata['extension']);
        $this->assertSame('Planilla QA.png', $metadata['name']);
        $this->assertSame(strlen($content), $metadata['size']);
        $this->assertSame(hash('sha256', $content), $metadata['sha256']);
        $this->assertSame($content, file_get_contents($file->getRealPath()));
    }

    public function test_pdf_content_is_accepted_and_hashed(): void
    {
        $content = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $result = app(DocumentUploadValidator::class)->validate(UploadedFile::fake()->createWithContent('Autorización QA.PDF', $content));
        $this->assertSame('application/pdf', $result['mime']);
        $this->assertSame(hash('sha256', $content), $result['sha256']);
    }

    public function test_jpeg_content_uses_canonical_extension(): void
    {
        $result = app(DocumentUploadValidator::class)->validate(UploadedFile::fake()->image('foto.jpeg', 8, 8));
        $this->assertSame('image/jpeg', $result['mime']);
        $this->assertSame('jpg', $result['extension']);
    }

    public function test_html_php_and_svg_disguised_with_allowed_extensions_are_rejected(): void
    {
        $this->rejects(UploadedFile::fake()->createWithContent('comprobante.pdf', '<html><script>alert(1)</script></html>'));
        $this->rejects(UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1;'));
        $this->rejects(UploadedFile::fake()->createWithContent('foto.png', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'));
    }

    public function test_client_declared_mime_does_not_override_content_inspection(): void
    {
        $file = UploadedFile::fake()->createWithContent('falso.pdf', 'Esto no es un PDF.');
        $spoofed = new UploadedFile($file->getRealPath(), 'falso.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
        $this->assertSame('application/pdf', $spoofed->getClientMimeType());
        $this->rejects($spoofed);
    }

    public function test_real_image_with_disallowed_extension_is_rejected(): void
    {
        $this->rejects(UploadedFile::fake()->createWithContent('archivo.php', $this->png()));
        $this->rejects(UploadedFile::fake()->createWithContent('archivo.svg', $this->png()));
    }

    public function test_oversized_empty_missing_and_untrusted_path_are_rejected(): void
    {
        $this->rejects(UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf'));
        $this->rejects(UploadedFile::fake()->createWithContent('vacio.pdf', ''));
        $this->rejects(null);
        $this->rejects('C:/archivo.pdf');
    }

    public function test_original_name_must_fit_metadata_column_and_have_no_controls(): void
    {
        $this->rejects(UploadedFile::fake()->createWithContent(str_repeat('a', 256).'.png', $this->png()));
        $this->rejects(UploadedFile::fake()->createWithContent("nombre\nQA.png", $this->png()));
    }
}
