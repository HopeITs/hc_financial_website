<?php

namespace App\Services\Files;

use App\Services\Excel\HopeWorkbook;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * The files of the chosen operations in one ZIP (finance request of 2026-12-22), in the same folders as on the page:
 * the kind, the year, the operation, and its files numbered by their step. An Excel index lists every paper: the files,
 * the forms the program prints (with their address, for they are not files), and those missing.
 */
class FileArchive
{
    /** The most one ZIP takes; a larger choice is made in parts, by month or project. */
    public const MAX_FILES = 1000;

    public const MAX_BYTES = 300 * 1024 * 1024;

    /**
     * @param  list<FileFolder>  $folders
     * @return string the path of a temporary file the caller sends and deletes
     *
     * @throws FileArchiveException
     */
    public function make(array $folders, bool $rtl): string
    {
        $this->assertFits($folders);

        $disk = Storage::disk('local');
        $path = (string) tempnam(sys_get_temp_dir(), 'files');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new FileArchiveException(__('file_center.problem.failed'));
        }

        $used = [];
        $index = [];

        foreach ($folders as $folder) {
            $place = $this->unique(implode('/', [
                $this->safe(__('file_center.kinds.'.$folder->kind)), $folder->date?->format('Y') ?? '-', $this->safe($folder->title),
            ]), $used);

            foreach ($folder->papers as $paper) {
                $state = $paper->state;
                $where = $paper->url;

                if ($paper->state === FilePaper::FILE) {
                    if ($disk->exists($paper->path)) {
                        $where = $this->unique($place.'/'.sprintf('%02d', $paper->step).' - '.$this->fileName($paper), $used);
                        $zip->addFile($disk->path($paper->path), $where);
                    } else {
                        $state = 'lost';
                        $where = '';
                    }
                }

                $index[] = [
                    __('file_center.kinds.'.$folder->kind), $this->text($folder->title), $this->text($folder->project), $folder->date?->format('Y-m-d') ?? '',
                    $paper->step, $this->text($paper->label), __('file_center.states.'.$state), $this->text($where),
                ];
            }
        }

        $list = (new HopeWorkbook($rtl))->sheet(__('file_center.index'))->table(array_map(
            fn (string $column): string => __('file_center.columns.'.$column),
            ['kind', 'operation', 'project', 'date', 'step', 'paper', 'state', 'where'],
        ), $index)->save();

        $zip->addFile($list, $this->safe(__('file_center.index')).'.xlsx');
        $written = $zip->close();
        unlink($list);

        if (! $written) {
            @unlink($path);

            throw new FileArchiveException(__('file_center.problem.failed'));
        }

        return $path;
    }

    /**
     * @param  list<FileFolder>  $folders
     *
     * @throws FileArchiveException
     */
    private function assertFits(array $folders): void
    {
        $disk = Storage::disk('local');
        $count = 0;
        $bytes = 0;

        foreach ($folders as $folder) {
            foreach ($folder->files() as $file) {
                $count++;
                $bytes += $disk->exists($file->path) ? $disk->size($file->path) : 0;
            }
        }

        if ($count === 0) {
            throw new FileArchiveException(__('file_center.problem.empty'));
        }

        if ($count > self::MAX_FILES || $bytes > self::MAX_BYTES) {
            throw new FileArchiveException(__('file_center.problem.too_large', ['files' => self::MAX_FILES, 'size' => intdiv(self::MAX_BYTES, 1024 * 1024)]));
        }
    }

    /** The name the file was uploaded with, and the stored file's own extension: the one its content was checked for. */
    private function fileName(FilePaper $paper): string
    {
        $extension = strtolower(pathinfo($paper->path, PATHINFO_EXTENSION));
        // Not pathinfo: it can drop the first letters of an Arabic name.
        $name = $this->safe((string) preg_replace('/\.[A-Za-z0-9]{1,5}$/', '', $paper->name !== '' ? $paper->name : $paper->label));

        return $extension !== '' ? $name.'.'.$extension : $name;
    }

    /** A name every system can open: no separators or reserved characters, not hidden, not too long. */
    private function safe(string $name): string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\s\/\\\\:*?"<>|]+/u', ' ', $name), " .\t");

        return $name === '' ? '-' : trim(mb_substr($name, 0, 80), ' .');
    }

    /** Text that Excel must not read as a formula: a file's name or a title typed by a person may start like one. */
    private function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }

    /** @param  array<string, true>  $used */
    private function unique(string $path, array &$used): string
    {
        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $isFile = $extension !== '' && strlen($extension) <= 5 && preg_match('/^[a-z0-9]+$/', $extension) === 1;
        $base = $isFile ? substr($path, 0, -strlen($extension) - 1) : $path;
        $try = $path;

        for ($n = 2; isset($used[mb_strtolower($try)]); $n++) {
            $try = $base.' ('.$n.')'.($isFile ? '.'.$extension : '');
        }

        $used[mb_strtolower($try)] = true;

        return $try;
    }
}
