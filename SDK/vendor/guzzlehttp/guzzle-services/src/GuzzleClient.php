<?php
namespace GuzzleHttp\Command\Guzzle;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Command\CommandInterface;
use GuzzleHttp\Command\Guzzle\Handler\ValidatedDescriptionHandler;
use GuzzleHttp\Command\ServiceClient;
use GuzzleHttp\HandlerStack;




class GuzzleClient extends ServiceClient
{
     
    private $config;

     
    private $description;

    





















    public function __construct(
        ClientInterface $client,
        DescriptionInterface $description,
        callable $commandToRequestTransformer = null,
        callable $responseToResultTransformer = null,
        HandlerStack $commandHandlerStack = null,
        array $config = []
    ) {
        $this->config = $config;
        $this->description = $description;
        $serializer = $this->getSerializer($commandToRequestTransformer);
        $deserializer = $this->getDeserializer($responseToResultTransformer);

        parent::__construct($client, $serializer, $deserializer, $commandHandlerStack);
        $this->processConfig($config);
    }

    






    public function getCommand($name, array $args = [])
    {
        if (!$this->description->hasOperation($name)) {
            $name = ucfirst($name);
            if (!$this->description->hasOperation($name)) {
                throw new \InvalidArgumentException(
                    "No operation found named {$name}"
                );
            }
        }

         
        $args += $this->getConfig('defaults');

        return parent::getCommand($name, $args);
    }

    




    public function getDescription()
    {
        return $this->description;
    }

    





    private function getSerializer($commandToRequestTransformer)
    {
        return $commandToRequestTransformer ==! null
            ? $commandToRequestTransformer
            : new Serializer($this->description);
    }

    





    private function getDeserializer($responseToResultTransformer)
    {
        $process = (! isset($this->config['process']) || $this->config['process'] === true);

        return $responseToResultTransformer ==! null
            ? $responseToResultTransformer
            : new Deserializer($this->description, $process);
    }

    





    public function getConfig($option = null)
    {
        return $option === null
            ? $this->config
            : (isset($this->config[$option]) ? $this->config[$option] : []);
    }

    



    public function setConfig($option, $value)
    {
        $this->config[$option] = $value;
    }

    




    protected function processConfig(array $config)
    {
         
        if (!isset($config['defaults'])) {
            $config['defaults'] = [];
        }

         
        $stack = $this->getHandlerStack();

        if (!isset($config['validate']) || $config['validate'] === true) {
            $stack->push(new ValidatedDescriptionHandler($this->description), 'validate_description');
        }

        if (!isset($config['process']) || $config['process'] === true) {
             
             
             
        }
    }
}
