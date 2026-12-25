<?php
/**
 * Fake Airavata: answers the API server (8930) and the profile service (8962) over Thrift on TLS 1.2,
 * using the generated stubs. FakeGateway holds the data; methods it lacks get a value built from the
 * declared result type. Every call is appended to /shared/thrift.log with its arguments and byte length.
 *
 * Files in /shared control it: `reset` (changed content reseeds the data), `airavata-down` (refuses calls).
 */

require '/opt/vendor/autoload.php';
require __DIR__ . '/accounts.php';
require __DIR__ . '/FakeGateway.php';
require __DIR__ . '/permissions.php';

use Airavata\API\Error\AuthorizationException;
use Thrift\Exception\TException;
use Thrift\Protocol\TBinaryProtocol;
use Thrift\Transport\TTransport;
use Thrift\Type\TMessageType;
use Thrift\Type\TType;

// A stub file declares many classes, so load every file of the class's namespace directory.
spl_autoload_register(function ($class) {
    $directory = __DIR__ . '/../../libraries/' . dirname(str_replace('\\', '/', $class));
    foreach (glob("$directory/*.php") as $file) {
        if (!str_ends_with($file, 'ServiceProvider.php')) {
            require_once $file;
        }
    }
});

class ConnectionTransport extends TTransport
{
    public int $bytesRead = 0;
    private string $pending = '';

    /** @param $tcpSocket the same connection before TLS, to set TCP options on */
    public function __construct(public $stream, private Socket $tcpSocket)
    {
    }

    public function isOpen(): bool
    {
        return is_resource($this->stream);
    }

    public function open(): void
    {
    }

    public function close(): void
    {
        fclose($this->stream);
    }

    public function read(int $len): string
    {
        // Acknowledge at once: the gateway writes small packets and waits 40 ms for each delayed acknowledgement.
        socket_set_option($this->tcpSocket, SOL_TCP, 12 /* TCP_QUICKACK */, 1);
        $data = fread($this->stream, $len);
        if ($data === false || $data === '') {
            throw new EndOfConnection();
        }
        $this->bytesRead += strlen($data);
        return $data;
    }

    public function write(string $buf): void
    {
        $this->pending .= $buf;
    }

    public function flush(): void
    {
        fwrite($this->stream, $this->pending);
        $this->pending = '';
    }
}

class EndOfConnection extends Exception
{
}

const SERVICE_NAMESPACES = [
    'Airavata' => 'Airavata\API\Airavata',
    'IamAdminServices' => 'Airavata\Service\Iam\Admin\Services\CPI\IamAdminServices',
    'GroupManagerService' => 'Airavata\Service\Profile\Groupmanager\CPI\GroupManagerService',
    'TenantProfileService' => 'Airavata\Service\Profile\Tenant\CPI\TenantProfileService',
    'UserProfileService' => 'Airavata\Service\Profile\User\CPI\UserProfileService',
];

function withoutNulls($value)
{
    if (is_object($value) || is_array($value)) {
        return array_map('withoutNulls', array_filter((array) $value, fn ($item) => $item !== null));
    }
    return $value;
}

function valueForSpec(array $spec, string $name, int $depth = 0)
{
    switch ($spec['type']) {
        case TType::BOOL:
            return true;
        case TType::STRING:
            return $name;
        case TType::DOUBLE:
            return 1.5;
        case TType::I64:
            return FakeGateway::EPOCH_MS;
        case TType::STRUCT:
            $struct = new $spec['class']();
            foreach ($struct::$_TSPEC as $field) {
                if ($depth < 3) {
                    $struct->{$field['var']} = valueForSpec($field, $field['var'], $depth + 1);
                }
            }
            return $struct;
        case TType::LST:
        case TType::SET:
        case TType::MAP:
            return [];
        default:
            return 1;
    }
}

/** The API server checks permissions; the profile service does not. */
function checkPermission(FakeGateway $gateway, string $method, $arguments): void
{
    $userName = $arguments->authzToken->claimsMap['userName'] ?? null;
    if ($userName === null) {
        return; // calls that need no sign-in
    }
    $groups = $gateway->groupsOf($userName);
    $allowedCalls = in_array('readers', $groups) ? READ_ONLY_ADMINISTRATOR_CALLS : USER_CALLS;
    if (!in_array('admins', $groups) && !in_array($method, $allowedCalls)) {
        throw new AuthorizationException(['message' => 'User is not authenticated or authorized.']);
    }
}

function handleCall(ConnectionTransport $transport, FakeGateway $gateway): void
{
    $protocol = new TBinaryProtocol($transport);
    $transport->bytesRead = 0;
    $protocol->readMessageBegin($name, $type, $sequence);
    [$service, $method] = str_contains($name, ':') ? explode(':', $name) : ['Airavata', $name];

    $prefix = SERVICE_NAMESPACES[$service] . '_' . $method;
    if ($method === 'getAPIVersion' && $service === 'Airavata') {
        $prefix = 'Airavata\Base\API\BaseAPI_getAPIVersion';
    }
    $argumentsClass = "{$prefix}_args";
    $arguments = new $argumentsClass();
    $arguments->read($protocol);
    file_put_contents('/shared/thrift.log', json_encode([
        'call' => "$service.$method",
        'bytes' => $transport->bytesRead,
        'arguments' => withoutNulls($arguments),
    ]) . "\n", FILE_APPEND);

    $resultClass = "{$prefix}_result";
    $result = new $resultClass();
    $success = $result::$_TSPEC[0] ?? null;
    try {
        if ($service === 'Airavata') {
            checkPermission($gateway, $method, $arguments);
        }
        $handler = [$gateway, $service === 'Airavata' ? $method : lcfirst($service) . ucfirst($method)];
        $value = is_callable($handler) ? $handler($arguments)
            : ($success ? valueForSpec($success, "$method-result") : null);
        if ($success) {
            $result->success = $value;
        }
    } catch (TException $exception) {
        foreach ($result::$_TSPEC as $field) {
            if (isset($field['class']) && is_a($exception, $field['class'])) {
                $result->{$field['var']} = $exception;
            }
        }
    }

    $protocol->writeMessageBegin($name, TMessageType::REPLY, $sequence);
    $result->write($protocol);
    $protocol->writeMessageEnd();
    $transport->flush();
}

$context = stream_context_create(['ssl' => [
    'local_cert' => '/shared/server.pem',
    'local_pk' => '/shared/server.key',
    'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_SERVER,
]]);
$listeners = [];
foreach ([8930, 8962] as $port) {
    $listeners[] = stream_socket_server("tcp://0.0.0.0:$port", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context)
        ?: exit("Cannot listen on $port: $error\n");
}

$connections = [];
$gateway = new FakeGateway();
$seed = null;
while (true) {
    $readable = array_merge($listeners, array_column($connections, 'stream'));
    $write = $except = null;
    if (!stream_select($readable, $write, $except, null)) {
        continue;
    }
    clearstatcache();
    $requestedSeed = @file_get_contents('/shared/reset');
    if ($requestedSeed !== $seed) {
        $seed = $requestedSeed;
        $gateway = new FakeGateway();
    }
    foreach ($readable as $stream) {
        if (in_array($stream, $listeners, true)) {
            $accepted = stream_socket_accept($stream, 5);
            $tcpSocket = socket_import_stream($accepted);
            if (file_exists('/shared/airavata-down') || !@stream_socket_enable_crypto($accepted, true, STREAM_CRYPTO_METHOD_TLSv1_2_SERVER)) {
                fclose($accepted);
            } else {
                $connections[(int) $accepted] = new ConnectionTransport($accepted, $tcpSocket);
            }
            continue;
        }
        try {
            handleCall($connections[(int) $stream], $gateway);
        } catch (Throwable $failure) {
            if (!$failure instanceof EndOfConnection) {
                fwrite(STDERR, "$failure\n");
            }
            unset($connections[(int) $stream]);
            fclose($stream);
        }
    }
}
