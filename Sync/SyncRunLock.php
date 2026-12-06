<?php

declare(strict_types=1);

namespace MauticPlugin\MauticFlarumSyncBundle\Sync;

final class SyncRunLock
{
    /** @var resource|null */
    private $handle;

    public function acquire(): bool
    {
        $path = sys_get_temp_dir().'/mautic_flarum_sync_'.sha1((string) getcwd()).'.lock';
        $this->handle = fopen($path, 'c');

        return false !== $this->handle && flock($this->handle, LOCK_EX | LOCK_NB);
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
    }
}
