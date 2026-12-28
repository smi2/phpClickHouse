<?php

declare(strict_types=1);

namespace ClickHouseDB\Tests;

use ClickHouseDB\Exception\DatabaseException;
use ClickHouseDB\Statement;
use ClickHouseDB\Transport\CurlerRequest;
use ClickHouseDB\Transport\CurlerResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * With send_progress_in_http_headers the status is already 200 when a query fails,
 * and the body of some errors has no "DB::Exception", but the X-ClickHouse-Exception-Code header is still sent.
 *
 * @link https://github.com/smi2/phpClickHouse/issues/287
 */
#[Group('ExceptionCodeHeaderTest')]
final class ExceptionCodeHeaderTest extends TestCase
{
    private const BODY = "std::exception. Code: 1001, type: pqxx::unique_violation, e.what() = Failure during '[END COPY]': ERROR:  duplicate key value violates unique constraint \"t_pkey\"\nDETAIL:  Key (id)=(1) already exists.\n (version 26.8.51.4 (official build))";

    private function statement(string $body, ?string $exceptionCode): Statement
    {
        $responseMock = $this->createMock(CurlerResponse::class);
        $responseMock->method('http_code')->willReturn(200);
        $responseMock->method('error_no')->willReturn(0);
        $responseMock->method('error')->willReturn('');
        $responseMock->method('content_type')->willReturn('text/plain; charset=UTF-8');
        $responseMock->method('body')->willReturn($body);
        $responseMock->method('headers')->willReturnCallback(
            static fn (string $name): ?string => $name === 'X-ClickHouse-Exception-Code' ? $exceptionCode : null
        );

        $requestMock = $this->createMock(CurlerRequest::class);
        $requestMock->method('response')->willReturn($responseMock);
        $requestMock->method('isResponseExists')->willReturn(true);

        return new Statement($requestMock);
    }

    public function testIsErrorDetectsExceptionCodeHeader(): void
    {
        $this->assertTrue($this->statement(self::BODY, '1001')->isError());
    }

    public function testErrorUsesExceptionCodeHeader(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionCode(1001);
        $this->expectExceptionMessage('duplicate key value violates unique constraint');

        $this->statement(self::BODY, '1001')->error();
    }

    public function testNoErrorWithoutExceptionCodeHeader(): void
    {
        $this->assertFalse($this->statement('1', null)->isError());
    }
}
