<?php
namespace GuzzleHttp\Command\Guzzle;

use GuzzleHttp\Command\ToArrayInterface;




class Parameter implements ToArrayInterface
{
    private $originalData;

     
    private $name;

     
    private $description;

     
    private $type;

     
    private $required;

     
    private $enum;

     
    private $pattern;

     
    private $minimum;

     
    private $maximum;

     
    private $minLength;

     
    private $maxLength;

     
    private $minItems;

     
    private $maxItems;

     
    private $default;

     
    private $static;

     
    private $filters;

     
    private $location;

     
    private $sentAs;

     
    private $data;

     
    private $properties = [];

     
    private $additionalProperties;

     
    private $items;

     
    private $format;

    private $propertiesCache = null;

     
    private $serviceDescription;

    





























































































    public function __construct(array $data = [], array $options = [])
    {
        $this->originalData = $data;

        if (isset($options['description'])) {
            $this->serviceDescription = $options['description'];
            if (!($this->serviceDescription instanceof DescriptionInterface)) {
                throw new \InvalidArgumentException('description must be a Description');
            }
            if (isset($data['$ref'])) {
                if ($model = $this->serviceDescription->getModel($data['$ref'])) {
                    $name = isset($data['name']) ? $data['name'] : null;
                    $data = $model->toArray() + $data;
                    if ($name) {
                        $data['name'] = $name;
                    }
                }
            } elseif (isset($data['extends'])) {
                 
                 
                 
                if ($extends = $this->serviceDescription->getModel($data['extends'])) {
                    $data += $extends->toArray();
                }
            }
        }

         
        foreach ($data as $key => $value) {
            $this->{$key} = $value;
        }

        $this->required = (bool) $this->required;
        $this->data = (array) $this->data;

        if ($this->filters) {
            $this->setFilters((array) $this->filters);
        }

        if ($this->type == 'object' && $this->additionalProperties === null) {
            $this->additionalProperties = true;
        }
    }

    




    public function toArray()
    {
        return $this->originalData;
    }

    






    public function getValue($value)
    {
        if ($this->static || ($this->default !== null && $value === null)) {
            return $this->default;
        }

        return $value;
    }

    









    public function filter($value)
    {
         
        if ($this->format) {
            if (!$this->serviceDescription) {
                throw new \RuntimeException('No service description was set so '
                    . 'the value cannot be formatted.');
            }
            return $this->serviceDescription->format($this->format, $value);
        }

         
        if ($this->type == 'boolean' && !is_bool($value)) {
            $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

         
        if ($this->filters) {
            foreach ($this->filters as $filter) {
                if (is_array($filter)) {
                     
                    foreach ($filter['args'] as &$data) {
                        if ($data == '@value') {
                            $data = $value;
                        } elseif ($data == '@api') {
                            $data = $this;
                        }
                    }
                    $value = call_user_func_array(
                        $filter['method'],
                        $filter['args']
                    );
                } else {
                    $value = call_user_func($filter, $value);
                }
            }
        }

        return $value;
    }

    




    public function getName()
    {
        return $this->name;
    }

    




    public function setName($name)
    {
        $this->name = $name;
    }

    





    public function getWireName()
    {
        return $this->sentAs ?: $this->name;
    }

    




    public function getType()
    {
        return $this->type;
    }

    




    public function isRequired()
    {
        return $this->required;
    }

    




    public function getDefault()
    {
        return $this->default;
    }

    




    public function getDescription()
    {
        return $this->description;
    }

    




    public function getMinimum()
    {
        return $this->minimum;
    }

    




    public function getMaximum()
    {
        return $this->maximum;
    }

    




    public function getMinLength()
    {
        return $this->minLength;
    }

    




    public function getMaxLength()
    {
        return $this->maxLength;
    }

    




    public function getMaxItems()
    {
        return $this->maxItems;
    }

    




    public function getMinItems()
    {
        return $this->minItems;
    }

    




    public function getLocation()
    {
        return $this->location;
    }

    





    public function getSentAs()
    {
        return $this->sentAs;
    }

    








    public function getData($name = null)
    {
        if (!$name) {
            return $this->data;
        } elseif (isset($this->data[$name])) {
            return $this->data[$name];
        } elseif (isset($this->{$name})) {
            return $this->{$name};
        }

        return null;
    }

    




    public function isStatic()
    {
        return $this->static;
    }

    




    public function getFilters()
    {
        return $this->filters ?: [];
    }

    




    public function getProperties()
    {
        if (!$this->propertiesCache) {
            $this->propertiesCache = [];
            foreach (array_keys($this->properties) as $name) {
                $this->propertiesCache[$name] = $this->getProperty($name);
            }
        }

        return $this->propertiesCache;
    }

    






    public function getProperty($name)
    {
        if (!isset($this->properties[$name])) {
            return null;
        }

        if (!($this->properties[$name] instanceof self)) {
            $this->properties[$name]['name'] = $name;
            $this->properties[$name] = new static(
                $this->properties[$name],
                ['description' => $this->serviceDescription]
            );
        }

        return $this->properties[$name];
    }

    




    public function getAdditionalProperties()
    {
        if (is_array($this->additionalProperties)) {
            $this->additionalProperties = new static(
                $this->additionalProperties,
                ['description' => $this->serviceDescription]
            );
        }

        return $this->additionalProperties;
    }

    




    public function getItems()
    {
        if (is_array($this->items)) {
            $this->items = new static(
                $this->items,
                ['description' => $this->serviceDescription]
            );
        }

        return $this->items;
    }

    




    public function getEnum()
    {
        return $this->enum;
    }

    




    public function getPattern()
    {
        return $this->pattern;
    }

    




    public function getFormat()
    {
        return $this->format;
    }

    






    private function setFilters(array $filters)
    {
        $this->filters = [];
        foreach ($filters as $filter) {
            $this->addFilter($filter);
        }

        return $this;
    }

    







    private function addFilter($filter)
    {
        if (is_array($filter)) {
            if (!isset($filter['method'])) {
                throw new \InvalidArgumentException(
                    'A [method] value must be specified for each complex filter'
                );
            }
        }

        if (!$this->filters) {
            $this->filters = [$filter];
        } else {
            $this->filters[] = $filter;
        }

        return $this;
    }

    





    public function has($var)
    {
        if (!is_string($var)) {
            throw new \InvalidArgumentException('Expected a string. Got: ' . (is_object($var) ? get_class($var) : gettype($var)));
        }
        return isset($this->{$var}) && !empty($this->{$var});
    }
}
