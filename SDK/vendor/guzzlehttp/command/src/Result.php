<?php
namespace GuzzleHttp\Command;




class Result implements ResultInterface
{
    use HasDataTrait;

    


    public function __construct(array $data = [])
    {
        $this->data = $data;
    }
}
