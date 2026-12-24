<?php
namespace GuzzleHttp\Command\Guzzle;

use GuzzleHttp\Command\ToArrayInterface;




class Operation implements ToArrayInterface
{
     
    private $parameters = [];

     
    private $additionalParameters;

     
    private $description;

     
    private $config;

    




























    public function __construct(array $config = [], DescriptionInterface $description = null)
    {
        static $defaults = [
            'name' => '',
            'httpMethod' => '',
            'uri' => '',
            'responseModel' => null,
            'notes' => '',
            'summary' => '',
            'documentationUrl' => null,
            'deprecated' => false,
            'data' => [],
            'parameters' => [],
            'additionalParameters' => null,
            'errorResponses' => []
        ];

        $this->description = $description === null ? new Description([]) : $description;

        if (isset($config['extends'])) {
            $config = $this->resolveExtends($config['extends'], $config);
        }

        $this->config = $config + $defaults;

         
        if (isset($config['responseClass'])) {
            $this->config['responseModel'] = $config['responseClass'];
        }

        $this->resolveParameters();
    }

    


    public function toArray()
    {
        return $this->config;
    }

    




    public function getServiceDescription()
    {
        return $this->description;
    }

    




    public function getParams()
    {
        return $this->parameters;
    }

    




    public function getAdditionalParameters()
    {
        return $this->additionalParameters;
    }

    






    public function hasParam($name)
    {
        return isset($this->parameters[$name]);
    }

    






    public function getParam($name)
    {
        return isset($this->parameters[$name])
            ? $this->parameters[$name]
            : null;
    }

    




    public function getHttpMethod()
    {
        return $this->config['httpMethod'];
    }

    




    public function getName()
    {
        return $this->config['name'];
    }

    




    public function getSummary()
    {
        return $this->config['summary'];
    }

    




    public function getNotes()
    {
        return $this->config['notes'];
    }

    




    public function getDocumentationUrl()
    {
        return $this->config['documentationUrl'];
    }

    




    public function getResponseModel()
    {
        return $this->config['responseModel'];
    }

    




    public function getDeprecated()
    {
        return $this->config['deprecated'];
    }

    




    public function getUri()
    {
        return $this->config['uri'];
    }

    




    public function getErrorResponses()
    {
        return $this->config['errorResponses'];
    }

    







    public function getData($name = null)
    {
        if ($name === null) {
            return $this->config['data'];
        } elseif (isset($this->config['data'][$name])) {
            return $this->config['data'][$name];
        } else {
            return null;
        }
    }

    




    private function resolveExtends($name, array $config)
    {
        if (!$this->description->hasOperation($name)) {
            throw new \InvalidArgumentException('No operation named ' . $name);
        }

         
        $base = $this->description->getOperation($name)->toArray();
        $result = $config + $base;

        if (isset($base['parameters']) && isset($config['parameters'])) {
            $result['parameters'] = $config['parameters'] + $base['parameters'];
        }

        return $result;
    }

    




    private function resolveParameters()
    {
         
        foreach ($this->config['parameters'] as $name => $param) {
            if (!is_array($param)) {
                throw new \InvalidArgumentException(
                    "Parameters must be arrays, {$this->config['name']}.$name is ".gettype($param)
                );
            }
            $param['name'] = $name;
            $this->parameters[$name] = new Parameter(
                $param,
                ['description' => $this->description]
            );
        }

        if ($this->config['additionalParameters']) {
            if (is_array($this->config['additionalParameters'])) {
                $this->additionalParameters = new Parameter(
                    $this->config['additionalParameters'],
                    ['description' => $this->description]
                );
            } else {
                $this->additionalParameters = $this->config['additionalParameters'];
            }
        }
    }
}
