<?php
namespace GuzzleHttp\Command;

use GuzzleHttp\HandlerStack;








interface CommandInterface extends \ArrayAccess, \IteratorAggregate, \Countable, ToArrayInterface
{
    






    public function getHandlerStack();

    




    public function getName();

    






    public function hasParam($name);
}
