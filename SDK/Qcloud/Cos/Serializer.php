<?php

namespace Qcloud\Cos;

use GuzzleHttp\Command\CommandInterface;
use GuzzleHttp\Command\Guzzle\DescriptionInterface;
use GuzzleHttp\Command\Guzzle\Serializer as DefaultSerializer;
use Psr\Http\Message\RequestInterface;




class Serializer extends DefaultSerializer
{
    


    public function __construct(
        DescriptionInterface $description,
        array $requestLocations = []
    ) {
         
        $requestLocations['body'] = new Request\BodyLocation;
        parent::__construct($description, $requestLocations);
    }
    













    protected function prepareRequest(
        CommandInterface $command,
        RequestInterface $request
    ) {
		


































        return parent::prepareRequest($command, $request);
    }
}
