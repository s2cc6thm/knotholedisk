<?php
namespace GuzzleHttp\Command;

use GuzzleHttp\HandlerStack;




class Command implements CommandInterface
{
    use HasDataTrait;

     
    private $name;

     
    private $handlerStack;

    




    public function __construct(
        $name,
        array $args = [],
        HandlerStack $handlerStack = null
    ) {
        $this->name = $name;
        $this->data = $args;
        $this->handlerStack = $handlerStack;
    }

    public function getHandlerStack()
    {
        return $this->handlerStack;
    }

    public function getName()
    {
        return $this->name;
    }

    public function hasParam($name)
    {
        return array_key_exists($name, $this->data);
    }

    public function __clone()
    {
        if ($this->handlerStack) {
            $this->handlerStack = clone $this->handlerStack;
        }
    }
}
