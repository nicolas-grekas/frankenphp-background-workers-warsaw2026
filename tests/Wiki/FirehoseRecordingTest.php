<?php

namespace App\Tests\Wiki;

use App\Wiki\FirehoseRecording;
use PHPUnit\Framework\TestCase;

final class FirehoseRecordingTest extends TestCase
{
    public function testRoundTrip()
    {
        $path = tempnam(sys_get_temp_dir(), 'firehose');
        file_put_contents($path, FirehoseRecording::line(0.1234, '{"title":"Paris"}').FirehoseRecording::line(1.5, '{"title":"Kraków"}'));
        $recording = new FirehoseRecording($path);

        try {
            $this->assertTrue($recording->exists());
            $this->assertSame([
                ['at' => 0.123, 'data' => '{"title":"Paris"}'],
                ['at' => 1.5, 'data' => '{"title":"Kraków"}'],
            ], iterator_to_array($recording->events(), false));
        } finally {
            unlink($path);
        }

        $this->assertFalse($recording->exists());
    }
}
