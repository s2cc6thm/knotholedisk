<?php
namespace GuzzleHttp\Command\Guzzle\ResponseLocation;

use GuzzleHttp\Command\Guzzle\Parameter;
use GuzzleHttp\Command\ResultInterface;
use Psr\Http\Message\ResponseInterface;





interface ResponseLocationInterface
{
    










    public function before(
        ResultInterface $result,
        ResponseInterface $response,
        Parameter $model
    );

    








    public function after(
        ResultInterface $result,
        ResponseInterface $response,
        Parameter $model
    );

    









    public function visit(
        ResultInterface $result,
        ResponseInterface $response,
        Parameter $param
    );
}
