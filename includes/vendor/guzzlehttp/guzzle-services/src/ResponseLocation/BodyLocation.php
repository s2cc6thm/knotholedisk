<?php
namespace GuzzleHttp\Command\Guzzle\ResponseLocation;

use GuzzleHttp\Command\Guzzle\Parameter;
use GuzzleHttp\Command\ResultInterface;
use Psr\Http\Message\ResponseInterface;




class BodyLocation extends AbstractLocation
{

    




    public function __construct($locationName = 'body')
    {
        parent::__construct($locationName);
    }

    





    public function visit(
        ResultInterface $result,
        ResponseInterface $response,
        Parameter $param
    ) {
        $result[$param->getName()] = $param->filter($response->getBody());

        return $result;
    }
}
