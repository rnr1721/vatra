<?php

declare(strict_types=1);

namespace App\Infrastructure\Files;

use App\Application\Shared\FileStorage;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Files in a directory of the server. The names people gave them never become names on the disk. */
final readonly class LocalFiles implements FileStorage
{
    private const int PIECE = 262144;
    /** The database often lives on the same disk, and it must always have some place to write. */
    private const int KEEP_FREE = 200 * 1024 * 1024;

    public function __construct(#[Autowire('%env(resolve:FILES_DIR)%')] private string $directory)
    {
    }

    public function save(Uuid $id, $content, int $max): array
    {
        $path = $this->path($id);
        if (!is_dir(\dirname($path)) && !@mkdir(\dirname($path), 0700, true) && !is_dir(\dirname($path))) {
            throw new \RuntimeException(\sprintf('Cannot create %s. Files need a directory where the server may write, see FILES_DIR.', \dirname($path)));
        }
        $file = @fopen($path.'.new', 'x') ?: throw new \RuntimeException(\sprintf('Cannot write to %s.', \dirname($path)));
        chmod($path.'.new', 0600);
        $hash = hash_init('sha256');
        $size = 0;
        try {
            while (!feof($content)) {
                $piece = (string) fread($content, self::PIECE);
                $size += \strlen($piece);
                if ($size > $max) {
                    throw new DomainError('file_too_large', \sprintf('A file can have at most %d MB here.', intdiv($max, 1024 * 1024)));
                }
                if (@disk_free_space(\dirname($path)) < self::KEEP_FREE || \strlen($piece) !== @fwrite($file, $piece)) {
                    throw DomainError::conflict('no_space', 'The server has no space for this file. Whoever runs it has to make some.');
                }
                hash_update($hash, $piece);
            }
            fclose($file);
            rename($path.'.new', $path);
        } catch (\Throwable $error) {
            \is_resource($file) && fclose($file);
            @unlink($path.'.new');

            throw $error;
        }

        return [$size, hash_final($hash)];
    }

    public function open(Uuid $id)
    {
        return @fopen($this->path($id), 'r') ?: null;
    }

    public function delete(Uuid $id): void
    {
        @unlink($this->path($id));
    }

    /** The end of an id is random, so files spread evenly over directories. */
    private function path(Uuid $id): string
    {
        return $this->directory.'/'.substr($id->value, -2).'/'.$id->value;
    }
}
