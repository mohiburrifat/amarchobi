<?php

namespace App\Services;

use App\Models\Batch;
use Illuminate\Support\Str;
use RuntimeException;

/** Turns pasted links into photos: Google Drive, Google Photos, Dropbox and plain image or ZIP links. */
class LinkFetcher
{
    public function __construct(private SafeHttp $http, private PhotoIntake $intake) {}

    /** @return string[] */
    public static function split(string $text): array
    {
        preg_match_all('#https?://[^\s<>"]+#i', $text, $m);

        return array_slice(array_values(array_unique(array_map(fn ($u) => rtrim($u, '.,;)'), $m[0]))), 0, Limits::photos());
    }

    /** @param callable(int,int):void $progress */
    public function fetch(Batch $batch, callable $progress): void
    {
        $files = [];
        $errors = [];
        foreach (self::split((string) $batch->links) as $url) {
            try {
                array_push($files, ...$this->expand($url));
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        $files = array_slice($files, 0, Limits::photos());
        $added = 0;
        foreach ($files as $i => [$url, $name, $zipLikely]) {
            $progress($i, count($files));
            $tmp = $batch->dir('incoming').DIRECTORY_SEPARATOR.Str::random(12);
            try {
                $got = $this->http->download($url, $tmp, $zipLikely ? Limits::room() : min(Limits::fileBytes(), Limits::room()));
                $name = $name ?? $got['name'] ?? basename((string) parse_url($got['url'], PHP_URL_PATH));
                if ($this->intake->isZip($tmp)) {
                    $added += $this->intake->addZip($batch, $tmp);
                } elseif ($this->intake->add($batch, $tmp, $name)) {
                    $added++;
                } elseif (str_contains($got['type'], 'html')) {
                    $errors[] = 'One link opens a web page, not a photo. Open the photo itself and copy its link.';
                }
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            } finally {
                @unlink($tmp);
            }
        }
        if ($added === 0) {
            throw new RuntimeException($errors[0] ?? 'No JPG, PNG or WebP photos were found behind that link.');
        }
    }

    /** @return array<int, array{0: string, 1: ?string, 2: bool}> */
    private function expand(string $url): array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        if (in_array($host, ['drive.google.com', 'docs.google.com'], true)) {
            if (preg_match('#/folders/([\w-]{10,})#', $url, $m) || (str_contains($url, 'folderview') && preg_match('/([\w-]{10,})/', $q['id'] ?? '', $m))) {
                return $this->driveFolder($m[1]);
            }
            if (preg_match('#/file/d/([\w-]{10,})#', $url, $m) || preg_match('/^([\w-]{10,})$/', $q['id'] ?? '', $m)) {
                return [[$this->driveFile($m[1]), null, true]];
            }
            throw new RuntimeException('That Google Drive link is not a folder or a file.');
        }
        if (in_array($host, ['photos.app.goo.gl', 'photos.google.com'], true)) {
            return $this->photosAlbum($url);
        }
        if ($host === 'www.dropbox.com' || $host === 'dropbox.com') {
            unset($q['raw']);
            $q['dl'] = 1;

            return [['https://www.dropbox.com'.parse_url($url, PHP_URL_PATH).'?'.http_build_query($q), null, true]];
        }
        if (preg_match('/(1drv\.ms|onedrive\.live\.com|sharepoint\.com|wetransfer\.com|we\.tl|mega\.nz|icloud\.com)$/', $host)) {
            throw new RuntimeException('This service does not let other sites open its folders. Download the folder as a ZIP and upload that here.');
        }

        return [[$url, null, preg_match('/\.zip$/i', (string) parse_url($url, PHP_URL_PATH)) === 1]];
    }

    private function driveFile(string $id): string
    {
        $key = config('amarchobi.google_key');

        return $key
            ? "https://www.googleapis.com/drive/v3/files/$id?alt=media&supportsAllDrives=true&key=$key"
            : "https://drive.usercontent.google.com/download?id=$id&export=download&confirm=t";
    }

    private function driveFolder(string $root): array
    {
        $key = config('amarchobi.google_key');
        $found = [];
        $queue = [[$root, 0]];
        $seen = [];
        while ($queue && count($found) < Limits::photos()) {
            [$id, $depth] = array_shift($queue);
            if (isset($seen[$id]) || count($seen) > 3000) {
                continue;
            }
            $seen[$id] = true;
            $entries = $key ? $this->driveApi($id, $key) : self::parseDrivePage($this->http->text("https://drive.google.com/embeddedfolderview?id=$id#list"));
            foreach ($entries as [$kind, $eid, $name]) {
                if ($kind === 'folder' && $depth < 12) {
                    $queue[] = [$eid, $depth + 1];
                } elseif ($kind === 'file' && preg_match('/\.(jpe?g|png|webp|zip)$/i', $name)) {
                    $found[] = [$this->driveFile($eid), $name, (bool) preg_match('/\.zip$/i', $name)];
                }
            }
        }
        if (! $found) {
            throw new RuntimeException('No photos were found in that Google Drive folder. Check that sharing is set to "Anyone with the link".');
        }

        return $found;
    }

    private function driveApi(string $id, string $key): array
    {
        $out = [];
        $page = null;
        do {
            $json = json_decode($this->http->text('https://www.googleapis.com/drive/v3/files?'.http_build_query(array_filter([
                'q' => "'$id' in parents and trashed = false",
                'fields' => 'nextPageToken,files(id,name,mimeType)',
                'pageSize' => 1000,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
                'pageToken' => $page,
                'key' => $key,
            ]))), true) ?: [];
            foreach ($json['files'] ?? [] as $f) {
                $out[] = [$f['mimeType'] === 'application/vnd.google-apps.folder' ? 'folder' : 'file', $f['id'], $f['name']];
            }
            $page = $json['nextPageToken'] ?? null;
        } while ($page);

        return $out;
    }

    /** The plain list Google shows for embedded folders. Works without a key, but Google may change it. */
    public static function parseDrivePage(string $html): array
    {
        $out = [];
        preg_match_all('#<a href="https://drive\.google\.com/(?:drive/folders/|file/d/)([\w-]+)[^"]*".*?class="flip-entry-title">(.*?)</div>#s', $html, $m, PREG_SET_ORDER);
        foreach ($m as $e) {
            $out[] = [str_contains($e[0], '/drive/folders/') ? 'folder' : 'file', $e[1], html_entity_decode(strip_tags($e[2]), ENT_QUOTES)];
        }

        return $out;
    }

    private function photosAlbum(string $url): array
    {
        $urls = self::parseAlbumPage($this->http->text($url));
        if (! $urls) {
            throw new RuntimeException('No photos were found in that Google Photos album. Turn on link sharing for it, or download it as a ZIP.');
        }

        return array_map(fn ($u, $i) => [$u.'=d', null, false], $urls, array_keys($urls));
    }

    public static function parseAlbumPage(string $html): array
    {
        preg_match_all('#\["(https://lh3\.googleusercontent\.com/pw/[\w-]+)",\d+,\d+#', $html, $m);

        return array_values(array_unique($m[1]));
    }
}
