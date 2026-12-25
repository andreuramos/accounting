<?php

namespace Test\Integration\Transaction;

use App\Domain\Entities\Attachment;
use Psr\Http\Message\ResponseInterface;
use Test\Fixtures\Document;
use Test\Fixtures\Image;
use Test\Integration\EndpointTest;

class AttachmentEndpointTest extends EndpointTest
{
    private const DESCRIPTION = 'test_attachment';

    public function test_uploads_files_to_an_expense_lists_them_and_serves_them(): void
    {
        $this->loginAs($this->email);
        $id = $this->createExpense();

        $pdf = $this->upload($id, 'Factura Sullerica.pdf', Document::pdf());
        $photo = $this->upload($id, 'IMG_0042.HEIC', Image::heic());

        $this->assertEquals(201, $pdf->getStatusCode(), (string) $pdf->getBody());
        $uploaded = json_decode((string) $pdf->getBody(), true);
        $this->assertSame('Factura Sullerica.pdf', $uploaded['filename']);
        $this->assertSame('application/pdf', $uploaded['mime_type']);
        $this->assertSame(strlen(Document::pdf()), $uploaded['size_bytes']);
        $this->assertEquals(201, $photo->getStatusCode(), (string) $photo->getBody());

        $expense = json_decode((string) $this->client->get("expense/$id", ['headers' => $this->headers()])->getBody(), true);
        $this->assertSame(['Factura Sullerica.pdf', 'IMG_0042.HEIC'], array_column($expense['attachments'], 'filename'));
        $this->assertSame(['application/pdf', 'image/heic'], array_column($expense['attachments'], 'mime_type'));

        $file = $this->client->get("expense/$id/attachment/{$uploaded['id']}", ['headers' => $this->headers()]);
        $this->assertEquals(200, $file->getStatusCode());
        $this->assertSame(Document::pdf(), (string) $file->getBody());
        $this->assertSame('application/pdf', $file->getHeaderLine('Content-Type'));
        $this->assertSame('nosniff', $file->getHeaderLine('X-Content-Type-Options'));
        $this->assertStringContainsString('inline', $file->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('Factura Sullerica.pdf', $file->getHeaderLine('Content-Disposition'));
    }

    public function test_deletes_one_attachment(): void
    {
        $this->loginAs($this->email);
        $id = $this->createExpense();
        $kept = json_decode((string) $this->upload($id, 'kept.png', Image::png())->getBody(), true)['id'];
        $deleted = json_decode((string) $this->upload($id, 'deleted.jpg', Image::jpeg())->getBody(), true)['id'];

        $response = $this->client->delete("expense/$id/attachment/$deleted", ['headers' => $this->headers()]);

        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());
        $expense = json_decode((string) $this->client->get("expense/$id", ['headers' => $this->headers()])->getBody(), true);
        $this->assertSame([$kept], array_column($expense['attachments'], 'id'));
        $gone = $this->client->get("expense/$id/attachment/$deleted", ['headers' => $this->headers()]);
        $this->assertEquals(404, $gone->getStatusCode());
    }

    public function test_the_expenses_list_counts_the_attachments_of_each_expense(): void
    {
        $this->loginAs($this->email);
        $withFiles = $this->createExpense();
        $withoutFiles = $this->createExpense();
        $this->upload($withFiles, 'invoice.pdf', Document::pdf());
        $this->upload($withFiles, 'ticket.png', Image::png());

        $response = $this->client->get('expense', ['headers' => $this->headers()]);

        $counts = array_column(json_decode((string) $response->getBody(), true), 'attachment_count', 'id');
        $this->assertSame(2, $counts[$withFiles]);
        $this->assertSame(0, $counts[$withoutFiles]);
    }

    public function test_rejects_a_file_of_another_type_whatever_its_name(): void
    {
        $this->loginAs($this->email);
        $id = $this->createExpense();

        $response = $this->upload($id, 'invoice.pdf', '<html>not a pdf</html>');

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(
            ['error' => 'file: must be a PDF, JPEG, PNG or HEIC file'],
            json_decode((string) $response->getBody(), true),
        );
    }

    public function test_rejects_a_file_over_10_mb(): void
    {
        $this->loginAs($this->email);
        $id = $this->createExpense();

        $response = $this->upload($id, 'scan.pdf', Document::pdf() . str_repeat('x', Attachment::MAX_BYTES));

        $this->assertEquals(413, $response->getStatusCode());
        $this->assertEquals(['error' => 'file: must be at most 10 MB'], json_decode((string) $response->getBody(), true));
    }

    public function test_asks_for_the_file(): void
    {
        $this->loginAs($this->email);
        $id = $this->createExpense();

        $response = $this->client->post("expense/$id/attachment", [
            'multipart' => [['name' => 'other', 'contents' => 'x']],
            'headers' => $this->headers(),
        ]);

        $this->assertEquals(400, $response->getStatusCode());
        $this->assertEquals(['error' => 'file: is required'], json_decode((string) $response->getBody(), true));
    }

    public function test_an_income_is_not_an_expense(): void
    {
        $this->loginAs($this->email);
        $id = $this->createTransaction('income');

        $response = $this->upload($id, 'invoice.pdf', Document::pdf());

        $this->assertEquals(404, $response->getStatusCode());
        $this->assertEquals(['error' => "Expense $id not found"], json_decode((string) $response->getBody(), true));
    }

    public function test_the_attachments_of_another_account_are_not_found(): void
    {
        $this->loginAs($this->otherEmail());
        $id = $this->createExpense();
        $attachment = json_decode((string) $this->upload($id, 'theirs.pdf', Document::pdf())->getBody(), true)['id'];
        $this->loginAs($this->email);

        $path = "expense/$id/attachment/$attachment";
        $this->assertEquals(404, $this->client->get($path, ['headers' => $this->headers()])->getStatusCode());
        $this->assertEquals(404, $this->client->delete($path, ['headers' => $this->headers()])->getStatusCode());
        $this->assertEquals(404, $this->upload($id, 'mine.pdf', Document::pdf())->getStatusCode());
    }

    public function test_unauthorized_fails(): void
    {
        $this->assertEquals(401, $this->client->get('expense/1/attachment/1')->getStatusCode());
        $this->assertEquals(401, $this->client->delete('expense/1/attachment/1')->getStatusCode());
        $this->assertEquals(401, $this->client->post('expense/1/attachment')->getStatusCode());
    }

    public function tearDown(): void
    {
        parent::tearDown();
        $this->pdo->query('DELETE FROM transaction WHERE description = "' . self::DESCRIPTION . '"');
        $this->deleteUser($this->email);
        $this->deleteUser($this->otherEmail());
    }

    private function loginAs(string $email): void
    {
        $this->registerUser($email, "pass");
        $this->login($email, "pass");
    }

    private function createExpense(): int
    {
        return $this->createTransaction('expense');
    }

    private function createTransaction(string $direction): int
    {
        $response = $this->client->post($direction, [
            'body' => json_encode([
                'amount' => 1250,
                'description' => self::DESCRIPTION,
                'date' => '2026-12-01',
                'category' => 'fixed',
            ], JSON_THROW_ON_ERROR),
            'headers' => $this->headers(),
        ]);
        $this->assertEquals(200, $response->getStatusCode(), (string) $response->getBody());

        return json_decode((string) $response->getBody(), true)['id'];
    }

    private function upload(int $expenseId, string $filename, string $content): ResponseInterface
    {
        return $this->client->post("expense/$expenseId/attachment", [
            'multipart' => [['name' => 'file', 'contents' => $content, 'filename' => $filename]],
            'headers' => $this->headers(),
        ]);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->authToken];
    }

    private function otherEmail(): string
    {
        return 'other-' . $this->email;
    }
}
