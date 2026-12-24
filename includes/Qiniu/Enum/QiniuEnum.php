<?php

namespace Qiniu\Enum;

use MyCLabs\Enum\Enum;






abstract class QiniuEnum extends Enum
{
    



    public static function from($value)
    {
        $key = self::assertValidValueReturningKey($value);

        return self::__callStatic($key, array());
    }

    







    private static function assertValidValueReturningKey($value)
    {
        if (false === ($key = self::search($value))) {
            throw new \UnexpectedValueException("Value '$value' is not part of the enum " . __CLASS__);
        }

        return $key;
    }
}
