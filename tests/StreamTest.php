<?php declare(strict_types=1);

namespace Tests\Nyholm\Psr7;

use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\ErrorHandler\ErrorHandler as SymfonyErrorHandler;

/**
 * @covers \Nyholm\Psr7\Stream
 */
class StreamTest extends TestCase
{
    public function testConstructorInitializesProperties()
    {
        $handle = \fopen('php://temp', 'r+');
        \fwrite($handle, 'data');
        $stream = Stream::create($handle);
        $this->assertTrue($stream->isReadable());
        $this->assertTrue($stream->isWritable());
        $this->assertTrue($stream->isSeekable());
        $this->assertEquals('php://temp', $stream->getMetadata('uri'));
        $this->assertIsArray($stream->getMetadata());
        $this->assertEquals(4, $stream->getSize());
        $this->assertFalse($stream->eof());
        $stream->close();
    }

    public function testConstructorSeekWithStringContent()
    {
        $content = \str_repeat('Hello', 50000);
        $stream = Stream::create($content);
        $this->assertTrue($stream->isReadable());
        $this->assertTrue($stream->isWritable());
        $this->assertTrue($stream->isSeekable());
        $this->assertEquals('Nyholm-Psr7-Zval://', $stream->getMetadata('uri'));
        $this->assertTrue(\is_array($stream->getMetadata()));
        $this->assertSame(250000, $stream->getSize());
        $this->assertFalse($stream->eof());
        $this->assertSame($content, $stream->getContents());
        $stream->close();

        $stream = Stream::create('Hello');
        $this->assertEquals('php://memory', $stream->getMetadata('uri'));
        $this->assertSame('Hello', $stream->getContents());
    }

    public function testStreamClosesHandleOnDestruct()
    {
        $handle = \fopen('php://temp', 'r');
        $stream = Stream::create($handle);
        unset($stream);
        $this->assertFalse(\is_resource($handle));
    }

    public function testConvertsToString()
    {
        $handle = \fopen('php://temp', 'w+');
        \fwrite($handle, 'data');
        $stream = Stream::create($handle);
        $this->assertEquals('data', (string) $stream);
        $this->assertEquals('data', (string) $stream);
        $stream->close();
    }

    public function testBuildFromString()
    {
        $stream = Stream::create('data');
        $this->assertEquals('data', $stream->getContents());
        $this->assertEquals('data', $stream->__toString());
        $stream->close();
    }

    public function testGetsContents()
    {
        $handle = \fopen('php://temp', 'w+');
        \fwrite($handle, 'data');
        $stream = Stream::create($handle);
        $this->assertEquals('', $stream->getContents());
        $stream->seek(0);
        $this->assertEquals('data', $stream->getContents());
        $this->assertEquals('', $stream->getContents());
    }

    public function testChecksEof()
    {
        $handle = \fopen('php://temp', 'w+');
        \fwrite($handle, 'data');
        $stream = Stream::create($handle);
        $this->assertFalse($stream->eof());
        $stream->read(4);
        $this->assertTrue($stream->eof());
        $stream->close();
    }

    public function testGetSize()
    {
        $size = \filesize(__FILE__);
        $handle = \fopen(__FILE__, 'r');
        $stream = Stream::create($handle);
        $this->assertEquals($size, $stream->getSize());
        // Load from cache
        $this->assertEquals($size, $stream->getSize());
        $stream->close();
    }

    public function testEnsuresSizeIsConsistent()
    {
        $h = \fopen('php://temp', 'w+');
        $this->assertEquals(3, \fwrite($h, 'foo'));
        $stream = Stream::create($h);
        $this->assertEquals(3, $stream->getSize());
        $this->assertEquals(4, $stream->write('test'));
        $this->assertEquals(7, $stream->getSize());
        $this->assertEquals(7, $stream->getSize());
        $stream->close();
    }

    public function testProvidesStreamPosition()
    {
        $handle = \fopen('php://temp', 'w+');
        $stream = Stream::create($handle);
        $this->assertEquals(0, $stream->tell());
        $stream->write('foo');
        $this->assertEquals(3, $stream->tell());
        $stream->seek(1);
        $this->assertEquals(1, $stream->tell());
        $this->assertSame(\ftell($handle), $stream->tell());
        $stream->close();
    }

    public function testCanDetachStream()
    {
        $r = \fopen('php://temp', 'w+');
        $stream = Stream::create($r);
        $stream->write('foo');
        $this->assertTrue($stream->isReadable());
        $this->assertSame($r, $stream->detach());
        $stream->detach();

        $this->assertFalse($stream->isReadable());
        $this->assertFalse($stream->isWritable());
        $this->assertFalse($stream->isSeekable());

        $throws = function (callable $fn) use ($stream) {
            try {
                $fn($stream);
                $this->fail();
            } catch (\Exception $e) {
                // Suppress the exception
            }
        };

        $throws(function ($stream) {
            $stream->read(10);
        });
        $throws(function ($stream) {
            $stream->write('bar');
        });
        $throws(function ($stream) {
            $stream->seek(10);
        });
        $throws(function ($stream) {
            $stream->tell();
        });
        $throws(function ($stream) {
            $stream->eof();
        });
        $throws(function ($stream) {
            $stream->getSize();
        });
        $throws(function ($stream) {
            $stream->getContents();
        });
        if (\PHP_VERSION_ID >= 70400) {
            $throws(function ($stream) {
                (string) $stream;
            });
        } elseif (!(new \ReflectionMethod(StreamInterface::class, '__toString'))->hasReturnType()) {
            $this->assertSame('', (string) $stream);

            SymfonyErrorHandler::register();
            $throws(function ($stream) {
                (string) $stream;
            });
            \restore_error_handler();
            \restore_exception_handler();
        }

        $stream->close();
    }

    public function testCloseClearProperties()
    {
        $handle = \fopen('php://temp', 'r+');
        $stream = Stream::create($handle);
        $stream->close();

        $this->assertFalse($stream->isSeekable());
        $this->assertFalse($stream->isReadable());
        $this->assertFalse($stream->isWritable());
        $this->assertNull($stream->getSize());
        $this->assertEmpty($stream->getMetadata());
    }

    public function testUnseekableStreamWrapper()
    {
        \stream_wrapper_register('nyholm-psr7-test', TestStreamWrapper::class);
        $handle = \fopen('nyholm-psr7-test://', 'r');
        \stream_wrapper_unregister('nyholm-psr7-test');

        $stream = Stream::create($handle);
        $this->assertFalse($stream->isSeekable());
    }

    /**
     * @dataProvider fileModes
     */
    public function testFileModes(string $mode, bool $readable, bool $writable)
    {
        $filename = \tempnam(\sys_get_temp_dir(), 'nyholm-psr7');
        if ('x' === $mode[0]) {
            // This mode only opens files that do not exist yet
            \unlink($filename);
        }

        $handle = null;
        try {
            $handle = \fopen($filename, $mode);
            $stream = Stream::create($handle);

            $this->assertSame($readable, $stream->isReadable());
            $this->assertSame($writable, $stream->isWritable());
        } finally {
            // Windows cannot remove a file that is still open
            if (\is_resource($handle)) {
                \fclose($handle);
            }
            if (\file_exists($filename)) {
                \unlink($filename);
            }
        }
    }

    public function fileModes()
    {
        foreach (['r', 'w', 'a', 'x', 'c'] as $mode) {
            foreach (['', 'b', 't', 'e', 'be', 'eb'] as $flags) {
                yield $mode . $flags => [$mode . $flags, 'r' === $mode, 'r' !== $mode];
            }

            foreach (['+', '+b', 'b+', '+t', 't+', '+e', 'e+', '+be', 'b+e', 'be+'] as $flags) {
                yield $mode . $flags => [$mode . $flags, true, true];
            }
        }

        // PHP ignores the "w" and opens the file read-only
        yield 'rw' => ['rw', true, false];
    }

    /**
     * PHP gives these streams a mode of its own, like "w+b" or "a+b".
     *
     * @dataProvider memoryModes
     */
    public function testMemoryModes(string $mode)
    {
        $stream = Stream::create(\fopen('php://memory', $mode));

        $this->assertTrue($stream->isReadable());
        $this->assertTrue($stream->isWritable());
        $stream->close();
    }

    public function memoryModes()
    {
        return [['r+'], ['rw'], ['w'], ['w+'], ['a'], ['a+']];
    }
}

class TestStreamWrapper
{
    public $context;

    public function stream_open()
    {
        return true;
    }

    public function stream_seek(int $offset, int $whence = \SEEK_SET)
    {
        return false;
    }

    public function stream_eof()
    {
        return true;
    }
}
