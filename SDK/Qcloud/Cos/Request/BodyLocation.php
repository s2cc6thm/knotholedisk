<?php

namespace Qcloud\Cos\Request;

use GuzzleHttp\Command\Guzzle\RequestLocation\AbstractLocation;
use GuzzleHttp\Command\CommandInterface;
use GuzzleHttp\Command\Guzzle\Parameter;
use GuzzleHttp\Psr7;
use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\RequestInterface;





class BodyLocation extends AbstractLocation
{

    




    public function __construct($locationName = 'body')
    {
        parent::__construct($locationName);
    }

    






    public function visit(
        CommandInterface $command,
        RequestInterface $request,
        Parameter $param
    ) {
        $value = $request->getBody()->getContents();
        if ('' !== $value) {
            throw new \RuntimeException('Only one "body" location may exist per operation');
        }
         
        $value = $command[$param->getName()];
        return $request->withBody(Psr7\Utils::streamFor($value));
    }
}
