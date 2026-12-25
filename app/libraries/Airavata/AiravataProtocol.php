<?php namespace Airavata;

use Thrift\Protocol\TBinaryProtocol;
use Thrift\Transport\TTransport;

/**
 * Binary protocol for the generated Airavata stubs.
 * Form values reach the stubs as strings, so numbers are converted here: "" becomes 0, "30" becomes 30.
 */
class AiravataProtocol extends TBinaryProtocol
{
    /** @param string|null $serviceName set on a port that several services share */
    public function __construct(TTransport $transport, private ?string $serviceName = null)
    {
        parent::__construct($transport);
    }

    public function writeMessageBegin(string $name, int $type, int $seqid): int
    {
        return parent::writeMessageBegin($this->serviceName ? "$this->serviceName:$name" : $name, $type, $seqid);
    }

    public function writeBool(mixed $bool): int
    {
        return parent::writeBool((bool) $bool);
    }

    public function writeI32(mixed $i32): int
    {
        return parent::writeI32((int) $i32);
    }

    public function writeI64(mixed $i64): int
    {
        return parent::writeI64((int) $i64);
    }

    public function writeDouble(mixed $dub): int
    {
        return parent::writeDouble((float) $dub);
    }
}
