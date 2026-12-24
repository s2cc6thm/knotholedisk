<?php
namespace GuzzleHttp\Command\Guzzle;

use GuzzleHttp\Psr7\Uri;

interface DescriptionInterface
{
    




    public function getBaseUri();

    




    public function getOperations();

    






    public function hasOperation($name);

    







    public function getOperation($name);

    







    public function getModel($id);

    




    public function getModels();

    






    public function hasModel($id);

    




    public function getApiVersion();

    




    public function getName();

    




    public function getDescription();

    







    public function format($format, $input);

    







    public function getData($key = null);
}
