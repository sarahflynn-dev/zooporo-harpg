<?php
// Linked images: a picture shown from another site (its link is stored, not the file). To make a
// thumbnail the site downloads it once, cuts the thumbnail, and throws the download away, so only
// the small thumbnail takes up space here.
//
// Downloading a web address someone typed is done carefully: http(s) only, to public internet
// addresses only (never this server, its network or cloud metadata addresses, checked again on every
// redirect and pinned so the name can't be switched mid-request), at most REMOTE_IMAGE_MAX_BYTES,
// with a short timeout, and the result must really be a JPG, PNG, WebP or GIF.

const REMOTE_IMAGE_MAX_BYTES = 10 * 1024 * 1024;
const REMOTE_IMAGE_TIMEOUT = 10; // seconds
const REMOTE_IMAGE_REDIRECTS = 3;

/**
 * Downloads the picture at $url into a temporary file and returns its path (deleted when the request
 * ends). The same link is only downloaded once per request. Throws with a message for the user.
 */
function fetch_remote_image(string $url, string $label = 'The linked image'): string
{
    static $cache = [];
    if (isset($cache[$url])) return $cache[$url];

    $current = $url;
    for ($hop = 0; ; $hop++) {
        [$status, $headers, $fp] = remote_image_request($current, $label);
        if ($status >= 300 && $status < 400 && isset($headers['location'])) {
            fclose($fp);
            if ($hop >= REMOTE_IMAGE_REDIRECTS) throw new RuntimeException("$label couldn't be loaded: its link redirects too many times.");
            $current = remote_resolve_location($current, $headers['location']);
            continue;
        }
        if ($status !== 200) {
            fclose($fp);
            throw new RuntimeException("$label couldn't be loaded from its link (the site answered $status). Check that the link opens the picture itself.");
        }
        break;
    }

    if (isset($headers['content-length']) && (int) $headers['content-length'] > REMOTE_IMAGE_MAX_BYTES) {
        fclose($fp);
        throw new RuntimeException("$label is too large to make a thumbnail from (over 10 MB).");
    }
    $data = '';
    while (!feof($fp) && strlen($data) <= REMOTE_IMAGE_MAX_BYTES) {
        $chunk = fread($fp, 65536);
        if ($chunk === false) break;
        $data .= $chunk;
        if (stream_get_meta_data($fp)['timed_out']) {
            fclose($fp);
            throw new RuntimeException("$label took too long to download.");
        }
    }
    fclose($fp);
    if (strlen($data) > REMOTE_IMAGE_MAX_BYTES) throw new RuntimeException("$label is too large to make a thumbnail from (over 10 MB).");

    $path = tempnam(sys_get_temp_dir(), 'zimg');
    file_put_contents($path, $data);
    register_shutdown_function(fn() => is_file($path) && unlink($path));

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $size = isset(UPLOAD_TYPES[$mime]) ? @getimagesize($path) : false;
    if ($size === false) throw new RuntimeException("$label's link doesn't lead to a JPG, PNG, WebP or GIF picture. Use the link to the image file itself (right-click the picture, then Copy image address).");
    if ($size[0] * $size[1] > UPLOAD_MAX_PIXELS) throw new RuntimeException("$label is too large; keep it under 40 megapixels.");

    return $cache[$url] = $path;
}

/** One GET to a vetted address, without following redirects. Returns [status, lowercase headers, open stream]. */
function remote_image_request(string $url, string $label): array
{
    $parts = parse_url($url);
    $scheme = strtolower($parts['scheme'] ?? '');
    $host = strtolower(trim($parts['host'] ?? '', '[]'));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
        throw new RuntimeException("$label's link must be a web address (http:// or https://).");
    }
    $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
    if (!in_array($port, [80, 443, 8080, 8443], true)) throw new RuntimeException("$label's link uses a port this site won't load from.");

    $ip = remote_public_ip($host);
    if ($ip === null) throw new RuntimeException("$label's link points to an address this site won't load from.");

    // Connect to the checked IP, sending the real host name (and using it for HTTPS certificates),
    // so a second DNS lookup can't swap in another address.
    $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    $ipPart = str_contains($ip, ':') ? "[$ip]" : $ip;
    $defaultPort = $scheme === 'https' ? 443 : 80;
    $hostHeader = $host . ($port !== $defaultPort ? ":$port" : '');
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => REMOTE_IMAGE_TIMEOUT,
            'protocol_version' => 1.1,
            'header' => "Host: $hostHeader\r\nUser-Agent: ZooporoHARPG-thumbnails/1.0\r\nAccept: image/avif,image/webp,image/png,image/jpeg,image/gif;q=0.9,*/*;q=0.1\r\nConnection: close\r\n",
        ],
        'ssl' => ['peer_name' => $host, 'verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true],
    ]);
    $fp = @fopen("$scheme://$ipPart:$port$path", 'rb', false, $context);
    if (!$fp) throw new RuntimeException("$label couldn't be loaded from its link. Check that the link is right and the site is up.");
    stream_set_timeout($fp, REMOTE_IMAGE_TIMEOUT);

    $status = 0;
    $headers = [];
    foreach (stream_get_meta_data($fp)['wrapper_data'] ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            $headers = []; // keep only the last response's headers
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }
    }
    return [$status, $headers, $fp];
}

/** The host's first address if it's a public internet address, else null (also for private, loopback, link-local or reserved ones). */
function remote_public_ip(string $host): ?string
{
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        $ips = [$host];
    } else {
        $ips = gethostbynamel($host) ?: [];
        if (!$ips && function_exists('dns_get_record')) {
            foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) $ips[] = $record['ipv6'];
        }
    }
    if (!$ips) return null;
    foreach ($ips as $ip) {
        // Every address must be public, so a name can't mix a public and a private one.
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        if (preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|0\.|169\.254\.|192\.0\.0\.|198\.1[89]\.)/', $ip)) return null; // shared/test ranges
        if (stripos($ip, '::ffff:') === 0 || stripos($ip, 'fc') === 0 || stripos($ip, 'fd') === 0 || stripos($ip, 'fe80') === 0) return null;
    }
    return $ips[0];
}

/** A redirect's Location made absolute against the URL it came from. */
function remote_resolve_location(string $from, string $location): string
{
    if (preg_match('#^https?://#i', $location)) return $location;
    $p = parse_url($from);
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (str_starts_with($location, '//')) return $p['scheme'] . ':' . $location;
    if (str_starts_with($location, '/')) return $origin . $location;
    $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
    return $origin . $dir . $location;
}

/** Where a picture is shown from: its uploaded file, else its link. */
function picture_src(?string $file, ?string $url): ?string
{
    return character_image_url($file) ?? ($url ?: null);
}
