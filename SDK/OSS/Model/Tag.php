<?php

namespace OSS\Model;





class Tag
{
    





    public function __construct($key, $value)
    {
        $this->key = $key;
        $this->value = $value;
    }

    


    public function getKey()
    {
        return $this->key;
    }

    


    public function getValue()
    {
        return $this->value;
    }

    private $key = "";
    private $value = "";
}