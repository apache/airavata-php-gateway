<?php
/** Browser-like client that also reports what the gateway sent to Airavata, Keycloak and SMTP. */
class GatewayClient
{
    const MAIL_API = 'http://mail:8025/api/v1';
    const DATA_ROOT = '/var/www/experimentData';
    const APP_STORAGE = __DIR__ . '/../../storage';

    private $curl;
    private $lastMailCode = '';
    private $formToken = '';

    public function __construct(private string $baseUrl)
    {
        $this->resetSession();
    }

    /** Gives the gateway fresh fake data and files, and the client a new session. */
    public function startScenario(string $name, array $config): void
    {
        exec('rm -rf /shared/accounts.json /shared/airavata-down ' . self::DATA_ROOT . '/* ' . self::APP_STORAGE . '/cache/* ' . self::APP_STORAGE . '/framework/cache/data/*');
        file_put_contents('/shared/pga_config.json', json_encode($config));
        file_put_contents('/shared/reset', $name . microtime());
        mkdir(self::DATA_ROOT . '/user1/projectp1/run/ARCHIVE', 0777, true);
        file_put_contents(self::DATA_ROOT . '/user1/projectp1/run/in put.txt', "uploaded input\n");
        file_put_contents(self::DATA_ROOT . '/user1/projectp1/run/ARCHIVE/result.bin', str_repeat("\0\1", 2048));
        exec('chmod -R 0777 ' . self::DATA_ROOT . ' && find ' . self::DATA_ROOT . ' -exec touch -d "2020-01-02 03:04:05" {} +');
        $this->resetSession();
    }

    public function resetSession(): void
    {
        $this->formToken = '';
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60]);
    }

    /** $options: ajax (bool), json (bool), files (form field => file name), referer (path), token (false: send none). */
    public function send(string $method, string $path, array $parameters = [], array $options = []): array
    {
        if ($path === 'logout') {
            $this->formToken = '';
        }
        $this->takeBackendCalls();
        array_walk_recursive($parameters, function (&$value) {
            $value = str_replace('{mail-code}', $this->lastMailCode, (string) $value);
        });
        $url = "$this->baseUrl/" . ltrim($path, '/');
        $headers = ['Expect:', 'Sec-Fetch-Site: same-origin'];
        if ($options['ajax'] ?? false) {
            $headers[] = 'X-Requested-With: XMLHttpRequest';
        }
        if (isset($options['referer'])) {
            $headers[] = "Referer: $this->baseUrl/{$options['referer']}";
        }
        if ($method === 'GET') {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
            $url .= $parameters ? '?' . http_build_query($parameters) : '';
        } else {
            if ($options['token'] ?? true) {
                if ($this->formToken === '') {
                    $this->send('GET', 'airavata/down');
                }
                if ($options['ajax'] ?? $options['json'] ?? false) {
                    $headers[] = "X-CSRF-TOKEN: $this->formToken";
                } else {
                    $parameters['_token'] = $this->formToken;
                }
            }
            curl_setopt($this->curl, CURLOPT_POST, true);
            if ($options['json'] ?? false) {
                $headers[] = 'Content-Type: application/json';
                $body = json_encode($parameters);
            } elseif (isset($options['files'])) {
                $body = [];
                foreach (explode('&', http_build_query($parameters)) as $pair) {
                    [$name, $value] = array_map('urldecode', explode('=', $pair));
                    $body[$name] = $value;
                }
                foreach ($options['files'] as $field => $fileName) {
                    $body[$field] = new CURLStringFile("content of $fileName\n", $fileName, 'text/plain');
                }
            } else {
                $body = http_build_query($parameters);
            }
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($this->curl, CURLOPT_URL, $url);
        curl_setopt($this->curl, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($this->curl);
        if ($response === false) {
            throw new RuntimeException("$method $url: " . curl_error($this->curl));
        }
        $headerSize = curl_getinfo($this->curl, CURLINFO_HEADER_SIZE);
        $responseHeaders = substr($response, 0, $headerSize);
        if (preg_match('/<meta name="csrf-token" content="(\w+)"/', $response, $match)) {
            $this->formToken = $match[1];
        }
        $header = fn ($name) => preg_match("/^$name: *(.*?)\\r$/mi", $responseHeaders, $match) ? $match[1] : null;

        return [
            'status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            'location' => $header('Location'),
            'type' => $header('Content-Type'),
            'disposition' => $header('Content-Disposition'),
            'body' => substr($response, $headerSize),
        ] + $this->takeBackendCalls();
    }

    private function takeBackendCalls(): array
    {
        $calls = [];
        foreach (['thrift', 'keycloak'] as $backend) {
            $log = "/shared/$backend.log";
            $calls[$backend] = file_exists($log) ? array_map(fn ($line) => json_decode($line, true), file($log)) : [];
            @unlink($log);
        }
        $calls['mail'] = [];
        foreach (json_decode(file_get_contents(self::MAIL_API . '/messages'), true)['messages'] as $summary) {
            $message = json_decode(file_get_contents(self::MAIL_API . "/message/{$summary['ID']}"), true);
            $calls['mail'][] = [
                'from' => $message['From'], 'to' => $message['To'], 'subject' => $message['Subject'],
                'html' => $message['HTML'], 'text' => $message['Text'],
            ];
            if (preg_match('/code=(\w+)/', $message['HTML'], $match)) {
                $this->lastMailCode = $match[1];
            }
        }
        if ($calls['mail']) {
            file_get_contents(self::MAIL_API . '/messages', false, stream_context_create(['http' => ['method' => 'DELETE']]));
        }
        return $calls;
    }
}
