<?php

declare(strict_types=1);

namespace Tests\Nyholm\Psr7\Factory;

use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;

class Psr17FactoryTest extends TestCase
{
    public function testCreateResponse()
    {
        $factory = new Psr17Factory();
        $r = $factory->createResponse(200);
        $this->assertEquals('OK', $r->getReasonPhrase());

        $r = $factory->createResponse(200, '');
        $this->assertEquals('', $r->getReasonPhrase());

        $r = $factory->createResponse(200, 'Foo');
        $this->assertEquals('Foo', $r->getReasonPhrase());

        /*
         * Test for non-standard response codes
         */
        $r = $factory->createResponse(567);
        $this->assertEquals('', $r->getReasonPhrase());

        $r = $factory->createResponse(567, '');
        $this->assertEquals(567, $r->getStatusCode());
        $this->assertEquals('', $r->getReasonPhrase());

        $r = $factory->createResponse(567, 'Foo');
        $this->assertEquals(567, $r->getStatusCode());
        $this->assertEquals('Foo', $r->getReasonPhrase());
    }

    /**
     * @dataProvider fileModes
     */
    public function testCreateStreamFromFile(string $mode, bool $readable, bool $writable, string $expected)
    {
        $filename = \tempnam(\sys_get_temp_dir(), 'nyholm-psr7');
        \file_put_contents($filename, 'foo');
        if ('x' === $mode[0]) {
            // This mode only opens files that do not exist yet
            \unlink($filename);
        }

        $stream = null;
        try {
            $stream = (new Psr17Factory())->createStreamFromFile($filename, $mode);
            $this->assertSame($readable, $stream->isReadable());
            $this->assertSame($writable, $stream->isWritable());

            try {
                $written = $stream->write('b');
            } catch (\RuntimeException $e) {
                $written = null;
            }
            $this->assertSame($writable ? 1 : null, $written);

            $stream->rewind();
            try {
                $read = $stream->read(10);
            } catch (\RuntimeException $e) {
                $read = null;
            }
            $this->assertSame($readable ? $expected : null, $read);

            $stream->close();
            $this->assertSame($expected, \file_get_contents($filename));
        } finally {
            // Windows cannot remove a file that is still open
            if (null !== $stream) {
                $stream->close();
            }
            if (\file_exists($filename)) {
                \unlink($filename);
            }
        }
    }

    public function fileModes()
    {
        // mode, readable, writable, the file after writing "b" at the start of "foo"
        return [
            ['c', false, true, 'boo'],
            ['x', false, true, 'b'],
            ['ab', false, true, 'foob'],
            ['rb+', true, true, 'boo'],
            ['re', true, false, 'foo'],
            ['rw', true, false, 'foo'],
        ];
    }
}
