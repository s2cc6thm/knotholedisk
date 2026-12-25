<?php

declare(strict_types=1);

namespace RainbowDrive\File;

use Exception;
use Throwable;

final class FileFormatter
{
    public static function sizeFormat($size) {
    	if ($size<1024) {
    		$size.=' B';
    	} else {
    		$size/=1024;
    		if ($size<1024) {
    			$size=round($size, 2).' KB';
    		} else {
    			$size/=1024;
    			if ($size<1024) {
    				$size=round($size, 2).' MB';
    			} else {
    				$size/=1024;
    				if ($size<1024) {
    					$size=round($size, 2).' GB';
    				}
    			}
    		}
    	}
    	return $size;
    }

    public static function minetype($type) {
    	$mime = array (
	
    	'ai'  => 'application/postscript',
    	'eps'  => 'application/postscript',
    	'exe'  => 'application/octet-stream',
    	'doc'  => 'application/vnd.ms-word',
    	'xls'  => 'application/vnd.ms-excel',
    	'ppt'  => 'application/vnd.ms-powerpoint',
    	'pps'  => 'application/vnd.ms-powerpoint',
    	'pdf'  => 'application/pdf',
    	'xml'  => 'application/xml',
    	'odt'  => 'application/vnd.oasis.opendocument.text',
    	'swf'  => 'application/x-shockwave-flash',
	
    	'gz'  => 'application/x-gzip',
    	'tgz'  => 'application/x-gzip',
    	'bz'  => 'application/x-bzip2',
    	'bz2'  => 'application/x-bzip2',
    	'tbz'  => 'application/x-bzip2',
    	'zip'  => 'application/zip',
    	'rar'  => 'application/x-rar',
    	'tar'  => 'application/x-tar',
    	'7z'  => 'application/x-7z-compressed',
	
    	'txt'  => 'text/plain',
    	'php'  => 'text/x-php',
    	'html' => 'text/html',
    	'htm'  => 'text/html',
    	'js'  => 'text/javascript',
    	'css'  => 'text/css',
    	'rtf'  => 'text/rtf',
    	'rtfd' => 'text/rtfd',
    	'py'  => 'text/x-python',
    	'java' => 'text/x-java-source',
    	'rb'  => 'text/x-ruby',
    	'sh'  => 'text/x-shellscript',
    	'pl'  => 'text/x-perl',
    	'sql'  => 'text/x-sql',
	
    	'bmp'  => 'image/x-ms-bmp',
    	'jpg'  => 'image/jpeg',
    	'jpeg' => 'image/jpeg',
    	'gif'  => 'image/gif',
    	'png'  => 'image/png',
    	'tif'  => 'image/tiff',
    	'tiff' => 'image/tiff',
    	'tga'  => 'image/x-targa',
    	'ico'  => 'image/x-icon',
    	'svg'  => 'image/svg+xml',
    	'svgz'  => 'image/x-svgz',
    	'webp'  => 'image/webp',
    	'psd'  => 'image/vnd.adobe.photoshop',
    	'heic' => 'image/x-heic',
    	'exif' => 'image/jpeg',
	
    	'mp3'  => 'audio/mpeg',
    	'mid'  => 'audio/midi',
    	'ogg'  => 'audio/ogg',
    	'mp4a' => 'audio/mp4',
    	'm4a' => 'audio/m4a',
    	'wav'  => 'audio/wav',
    	'wma'  => 'audio/x-ms-wma',
	
    	'avi'  => 'video/x-msvideo',
    	'dv'  => 'video/x-dv',
    	'mp4'  => 'video/mp4',
    	'f4v'  => 'video/x-flv',
    	'mpeg' => 'video/mpeg',
    	'mpg'  => 'video/mpeg',
    	'mov'  => 'video/quicktime',
    	'wmv'  => 'video/x-ms-wmv',
    	'flv'  => 'video/x-flv',
    	'mkv'  => 'video/x-matroska',
    	'ts'  => 'video/mp2t',
    	'3gp'  => 'video/3gpp',
    	'3gpp'  => 'video/3gpp',
    	'webm'  => 'video/webm',
    	'm3u8'  => 'application/vnd.apple.mpegurl',
    	);
    	return isset($mime[$type]) ? $mime[$type] : 'application/octet-stream';
    }

    public static function fileTypeTone($type) {
    	$type = strtolower(trim((string)$type));
    	$groups = [
    		'image' => ['png','jpg','jpeg','gif','bmp','webp','ico','svg','svgz','tif','tiff','heic','psd','exif','pcx','tga','fpx','cdr','pcd','eps','ai','wmf','raw','ufo','jpc','jp2','jpx','xbm','wbmp','avif'],
    		'audio' => ['mp3','wav','wma','ogg','m4a','flac','ape','aac','ra','cda','midi','mid','aif','au','voc'],
    		'video' => ['mp4','webm','flv','f4v','mov','3gp','3gpp','avi','mpg','mpeg','wmv','mkv','ts','dat','asf','rm','rmvb','ram','divx','vob','qt','fli','flc','mod','m2t','swf','mts','m2ts','mpe','div','lavf','m3u8','m4v','ogm','ogv'],
    		'text' => ['txt','text','log','md','yaml','yml','conf','config','ini'],
    		'code' => ['c','cpp','cxx','rc','php','py','cs','h','htm','html','css','less','js','hdml','dtd','wml','xml','vbs','vb','rtx','xsd','dpr','sql','java','go','jsp','asp','aspx','asa','asax','pl','bat','cmd','rb','reg','sh','json','lua','r','mm','mak','swift','tpl'],
    		'archive' => ['zip','7z','rar','tgz','gz','xz','tar','jar','iso','z','zipx','cab','bz2','arj','lz','lzh'],
    		'word' => ['doc','docx','xps','rtf','wps','odt'],
    		'excel' => ['xls','xlsx','ods'],
    		'pdf' => ['pdf'],
    		'ppt' => ['ppt','pptx','pptm'],
    		'android' => ['apk'],
    		'apple' => ['ipa','dmg'],
    		'windows' => ['exe','appx','msi'],
    		'linux' => ['deb','rpm'],
    	];
    	foreach ($groups as $tone => $exts) {
    		if (in_array($type, $exts, true)) return $tone;
    	}
    	return 'file';
    }

    public static function fileTypeMeta($type) {
    	$tone = file_type_tone($type);
    	$icons = [
    		'image' => 'fa-file-image-o',
    		'audio' => 'fa-file-audio-o',
    		'video' => 'fa-file-video-o',
    		'text' => 'fa-file-text-o',
    		'code' => 'fa-file-code-o',
    		'archive' => 'fa-file-archive-o',
    		'word' => 'fa-file-word-o',
    		'excel' => 'fa-file-excel-o',
    		'pdf' => 'fa-file-pdf-o',
    		'ppt' => 'fa-file-powerpoint-o',
    		'android' => 'fa-android',
    		'apple' => 'fa-apple',
    		'windows' => 'fa-windows',
    		'linux' => 'fa-linux',
    		'file' => 'fa-file-o',
    	];
    	return ['tone' => $tone, 'icon' => $icons[$tone]];
    }

    public static function fileToneIconHtml($type, $class = 'ol-row-icon') {
    	$meta = file_type_meta($type);
    	return '<span class="' . $class . ' is-' . $meta['tone'] . '"><i class="fa ' . $meta['icon'] . '"></i></span>';
    }

    public static function typeToIcon($type) {
    	global $conf;
    	$type_image = explode('|',$conf['type_image']);
    	$type_audio = explode('|',$conf['type_audio']);
    	$type_video = explode('|',$conf['type_video']);
    	$type_image = array_merge($type_image, ['png','jpg','jpeg','gif','bmp','webp','ico','svg','svgz','tif','tiff','heic','psd','exif','pcx','tga','fpx','cdr','pcd','eps','ai','wmf','raw','ufo','jpc','jp2','jpx','xbm','wbmp','avif']);
    	$type_audio = array_merge($type_audio, ['mp3','wav','wma','ogg','m4a','flac','ape','aac','ra','cda','midi','mid','aif','au','voc']);
    	$type_video = array_merge($type_video, ['mp4','webm','flv','f4v','mov','3gp','3gpp','avi','mpg','mpeg','wmv','mkv','ts','dat','asf','rm','rmvb','ram','divx','vob','qt','fli','flc','mod','m2t','swf','mts','m2ts','mpe','div','lavf','m3u8','m4v','ogm','ogv']);
    	$type_text = ['txt','text','log','md','yaml','yml','conf','config','ini'];
    	$type_code = ['c','cpp','cxx','rc','php','py','cs','h','htm','html','css','less','js','hdml','dtd','wml','xml','vbs','vb','rtx','xsd','dpr','sql','java','go','jsp','asp','aspx','asa','asax','pl','bat','cmd','rb','reg','sh','json','lua','r','mm','mak','swift','tpl'];
    	$type_archive = ['zip','7z','rar','tgz','gz','xz','tar','jar','iso','z','zipx','cab','bz2','arj','lz','lzh'];
    	$type_word = ['doc','docx','xps','rtf','wps','odt'];
    	$type_excel = ['xls','xlsx','ods'];
    	$type_pdf = ['pdf'];
    	$type_powerpoint = ['ppt','pptx','pptm'];
    	$type_android = ['apk'];
    	$type_apple = ['ipa','dmg'];
    	$type_windows = ['exe','appx','msi'];
    	$type_linux = ['deb','rpm'];
    	if(in_array($type, $type_image)){
    		return 'fa-file-image-o';
    	}elseif(in_array($type, $type_audio)){
    		return 'fa-file-audio-o';
    	}elseif(in_array($type, $type_video)){
    		return 'fa-file-video-o';
    	}elseif(in_array($type, $type_text)){
    		return 'fa-file-text-o';
    	}elseif(in_array($type, $type_code)){
    		return 'fa-file-code-o';
    	}elseif(in_array($type, $type_archive)){
    		return 'fa-file-archive-o';
    	}elseif(in_array($type, $type_word)){
    		return 'fa-file-word-o';
    	}elseif(in_array($type, $type_excel)){
    		return 'fa-file-excel-o';
    	}elseif(in_array($type, $type_pdf)){
    		return 'fa-file-pdf-o';
    	}elseif(in_array($type, $type_powerpoint)){
    		return 'fa-file-powerpoint-o';
    	}elseif(in_array($type, $type_android)){
    		return 'fa-android';
    	}elseif(in_array($type, $type_apple)){
    		return 'fa-apple';
    	}elseif(in_array($type, $type_windows)){
    		return 'fa-windows';
    	}elseif(in_array($type, $type_linux)){
    		return 'fa-linux';
    	}else{
    		return 'fa-file-o';
    	}
    }

    public static function isView($type, ?array $confOverride = null): bool
    {
        $type = strtolower(trim((string) $type));
        if ($type === '') {
            return false;
        }
        $config = $confOverride;
        if ($config === null) {
            global $conf;
            $config = is_array($conf) ? $conf : [];
        }
        $typeImage = array_filter(explode('|', (string) ($config['type_image'] ?? '')), static fn (string $v): bool => $v !== '');
        $typeAudio = array_filter(explode('|', (string) ($config['type_audio'] ?? '')), static fn (string $v): bool => $v !== '');
        $typeVideo = array_filter(explode('|', (string) ($config['type_video'] ?? '')), static fn (string $v): bool => $v !== '');
        return in_array($type, $typeImage, true) || in_array($type, $typeAudio, true) || in_array($type, $typeVideo, true);
    }

    public static function getViewType($type, ?array $confOverride = null)
    {
        $type = strtolower(trim((string) $type));
        if ($type === '') {
            return false;
        }
        $config = $confOverride;
        if ($config === null) {
            global $conf;
            $config = is_array($conf) ? $conf : [];
        }
        $typeImage = array_filter(explode('|', (string) ($config['type_image'] ?? '')), static fn (string $v): bool => $v !== '');
        $typeAudio = array_filter(explode('|', (string) ($config['type_audio'] ?? '')), static fn (string $v): bool => $v !== '');
        $typeVideo = array_filter(explode('|', (string) ($config['type_video'] ?? '')), static fn (string $v): bool => $v !== '');
        $typeOffice = ['doc', 'docx', 'xps', 'rtf', 'wps', 'xls', 'xlsx', 'ppt', 'pptx'];
        if (in_array($type, $typeImage, true)) {
            return 'image';
        } elseif (in_array($type, $typeAudio, true)) {
            return 'audio';
        } elseif (in_array($type, $typeVideo, true)) {
            return 'video';
        } elseif (in_array($type, $typeOffice, true)) {
            return 'office';
        }
        return false;
    }
}
