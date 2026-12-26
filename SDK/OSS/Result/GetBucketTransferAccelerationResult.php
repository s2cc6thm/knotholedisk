<?php

namespace OSS\Result;
use OSS\Model\TransferAccelerationConfig;





class GetBucketTransferAccelerationResult extends Result
{
	


	protected function parseDataFromResponse()
	{
		$content = $this->rawResponse->body;
		$config = new TransferAccelerationConfig();
		$config->parseFromXml($content);
		return $config->getEnabled();
	}
}
