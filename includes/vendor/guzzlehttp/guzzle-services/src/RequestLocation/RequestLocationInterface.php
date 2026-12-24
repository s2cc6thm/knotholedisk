<?php

namespace GuzzleHttp\Command\Guzzle\RequestLocation;

use GuzzleHttp\Command\CommandInterface;
use GuzzleHttp\Command\Guzzle\Operation;
use GuzzleHttp\Command\Guzzle\Parameter;
use Psr\Http\Message\RequestInterface;




interface RequestLocationInterface
{
    








    public function visit(
        CommandInterface $command,
        RequestInterface $request,
        Parameter $param
    );

    








    public function after(
        CommandInterface $command,
        RequestInterface $request,
        Operation $operation
    );
}
