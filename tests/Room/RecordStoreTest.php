<?php

namespace App\Tests\Room;

use App\Room\RecordStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class RecordStoreTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/room-record-'.bin2hex(random_bytes(4)).'/room-record.json';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove(\dirname($this->file));
    }

    public function testTheRecordOutlivesTheProcess()
    {
        $record = ['seconds' => 3600.0, 'taps' => 144000, 'phones' => 380, 'at' => 1_800_000_063.5, 'beat' => null];

        (new RecordStore($this->file, new Filesystem()))->save($record);

        $this->assertSame($record, (new RecordStore($this->file, new Filesystem()))->load());
    }

    public function testNoRecord()
    {
        $store = new RecordStore($this->file, new Filesystem());
        $this->assertNull($store->load(), 'none yet');

        $store->save(['seconds' => 1.5, 'taps' => 60, 'phones' => 1, 'at' => 1_800_000_000.0, 'beat' => null]);
        $store->save(null);
        $this->assertNull($store->load(), 'after a reset');

        file_put_contents($this->file, '{');
        $this->assertNull($store->load(), 'not a record');
    }
}
