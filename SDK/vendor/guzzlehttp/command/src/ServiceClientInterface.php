<?php
namespace GuzzleHttp\Command;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Command\Exception\CommandException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;




interface ServiceClientInterface
{
    












    public function getCommand($name, array $args = []);

    







    public function execute(CommandInterface $command);

    






    public function executeAsync(CommandInterface $command);

    












    public function executeAll($commands, array $options = []);

    













    public function executeAllAsync($commands, array $options = []);

    




    public function getHttpClient();

    




    public function getHandlerStack();
}
