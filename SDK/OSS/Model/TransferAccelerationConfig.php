<?php

namespace OSS\Model;

use OSS\Core\OssException;





class TransferAccelerationConfig implements XmlConfig
{
	





	public function parseFromXml($strXml)
	{
		$xml = simplexml_load_string($strXml);
		if (isset($xml->Enabled)) {
			$this->enabled = (strval($xml->Enabled) === 'TRUE' || strval($xml->Enabled) === 'true') ? true : false;
		}
	}
	
	




	public function serializeToXml()
	{
		$xml = new \SimpleXMLElement('<?xml version="1.0" encoding="utf-8"?><TransferAccelerationConfiguration></TransferAccelerationConfiguration>');
		if (isset($this->enabled)) {
			if($this->enabled === true){
				$xml->addChild('Enabled','true');
			} else {
				$xml->addChild('Enabled','false');
			}
		}
		return $xml->asXML();
	}
	
	public function __toString()
	{
		return $this->serializeToXml();
	}
	
	
	


	public function getEnabled()
	{
		return $this->enabled;
	}
	
    


    public function setEnabled($enabled)
    {
        $this->enabled = $enabled;
    }

	


	private $enabled = false;
}


