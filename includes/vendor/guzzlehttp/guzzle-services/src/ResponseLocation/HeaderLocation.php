<?php
namespace GuzzleHttp\Command\Guzzle\ResponseLocation;

use GuzzleHttp\Command\Guzzle\Parameter;
use GuzzleHttp\Command\ResultInterface;
use Psr\Http\Message\ResponseInterface;




class HeaderLocation extends AbstractLocation
{

    




    public function __construct($locationName = 'header')
    {
        parent::__construct($locationName);
    }

    






    public function visit(
        ResultInterface $result,
        ResponseInterface $response,
        Parameter $param
    ) {
         
        $name = $param->getName();
        if ($header = $response->getHeader($param->getWireName())) {
            if (is_array($header)) {
                $header = array_shift($header);
            }
            $result[$name] = $param->filter($header);
        }

        return $result;
    }
}
