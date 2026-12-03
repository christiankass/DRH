<?php

namespace Tests\Feature\Personnel;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    private string $insp;

    private string $token;

    private string $employeeId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('sigrh.documents.disk'));
        $this->insp = $this->createOrganization('INSP');
        $this->createUser('rh@insp.test', [$this->insp], [$this->insp => ['employees.view', 'employees.manage', 'documents.view', 'documents.manage']]);
        $this->token = $this->login('rh@insp.test');
        $this->employeeId = $this->asToken($this->token)->postJson('/api/v1/employees', ['last_name' => 'Ilunga', 'sex' => 'M', 'hire_date' => '2024-01-01'])
            ->assertCreated()->json('data.id');
    }

    private function type(array $body): array
    {
        return $this->asToken($this->token)->postJson('/api/v1/document-types', $body)->assertCreated()->json('data');
    }

    public function test_upload_version_download_and_archive(): void
    {
        $diploma = $this->type(['code' => 'DIPLOMA', 'name' => ['fr' => 'Diplôme', 'en' => 'Diploma'], 'category' => 'education', 'is_required_for_employee' => true]);
        $this->asToken($this->token)->getJson("/api/v1/employees/{$this->employeeId}")->assertJsonPath('data.missing_documents.0.code', 'DIPLOMA');

        $doc = $this->asToken($this->token)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('diplome.pdf', '%PDF-1.4 premier'),
            'document_type_id' => $diploma['id'], 'employee_id' => $this->employeeId, 'title' => 'Licence en santé publique',
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame(1, $doc['version']);
        $this->assertSame(hash('sha256', '%PDF-1.4 premier'), $doc['checksum_sha256']);
        $this->asToken($this->token)->getJson("/api/v1/employees/{$this->employeeId}")->assertJsonCount(0, 'data.missing_documents');

        $v2 = $this->asToken($this->token)->post("/api/v1/documents/{$doc['id']}/versions", [
            'file' => UploadedFile::fake()->createWithContent('diplome-v2.pdf', '%PDF-1.4 second'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame(2, $v2['version']);
        $this->asToken($this->token)->getJson("/api/v1/documents/{$v2['id']}")->assertOk()
            ->assertJsonPath('data.previous_versions.0.status', 'superseded');

        $download = $this->asToken($this->token)->get("/api/v1/documents/{$v2['id']}/download")->assertOk();
        $this->assertSame('%PDF-1.4 second', $download->streamedContent());

        $this->asToken($this->token)->postJson("/api/v1/documents/{$v2['id']}/archive")->assertOk()->assertJsonPath('data.status', 'archived');
        $this->asToken($this->token)->getJson('/api/v1/documents')->assertJsonPath('meta.total', 0);
        $this->asToken($this->token)->getJson('/api/v1/documents?status=archived')->assertJsonPath('meta.total', 1);
    }

    public function test_confidential_documents_need_sensitive_access(): void
    {
        $type = $this->type(['code' => 'MEDICAL', 'name' => ['fr' => 'Certificat médical'], 'category' => 'other', 'confidentiality' => 'confidential']);
        // Sans habilitation aux données sensibles, impossible de déposer une pièce confidentielle.
        $this->asToken($this->token)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('certif.pdf', 'x'), 'document_type_id' => $type['id'],
            'employee_id' => $this->employeeId, 'confidentiality' => 'confidential',
        ], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_expiring_documents_are_listed_and_files_are_validated(): void
    {
        $id = $this->type(['code' => 'ID', 'name' => ['fr' => 'Pièce d\'identité'], 'category' => 'identity', 'has_expiry' => true]);
        $this->asToken($this->token)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('cni.pdf', 'x'), 'document_type_id' => $id['id'],
            'employee_id' => $this->employeeId, 'issued_on' => now()->subYears(5)->toDateString(), 'expires_on' => now()->addDays(10)->toDateString(),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->asToken($this->token)->getJson('/api/v1/documents?expiring=1')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.expires_soon', true);

        $this->asToken($this->token)->post('/api/v1/documents', [
            'file' => UploadedFile::fake()->createWithContent('virus.exe', 'MZ'), 'document_type_id' => $id['id'],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrorFor('file', 'error.errors');
    }
}
