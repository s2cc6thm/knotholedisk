<?php
namespace lib\Storage;
use \lib\IStorage;

class Local implements IStorage {
	private $path = null;
	private $readPaths = [];
	private $errmsg;

	public function __construct($filepath) {
		$privatePath = ROOT.'private_uploads/';
		if(!is_dir($privatePath)) mkdir($privatePath, 0750, true);
		$this->path = ($filepath && is_dir($filepath)) ? rtrim($filepath, '/\\').'/' : $privatePath;
		$this->readPaths[] = $privatePath;
		if(realpath($this->path) !== realpath($privatePath)) $this->readPaths[] = $this->path;
		$legacyPath = ROOT.'file/';
		if(is_dir($legacyPath) && realpath($legacyPath) !== realpath($privatePath) && realpath($legacyPath) !== realpath($this->path)) {
			$this->readPaths[] = $legacyPath;
		}
		return true;
	}

	public function getClient(){ return null; }
	public function errmsg(){ return $this->errmsg; }

	public function exists($name) {
		return $this->readPath($name) !== false;
	}

	private function readPath($name) {
		foreach($this->readPaths as $path){
			$target = $path.$name;
			if(is_file($target)) return $target;
		}
		return false;
	}

	public function get($name) {
		$path = $this->readPath($name);
		return $path === false ? false : file_get_contents($path);
	}

	public function downfile($name, $range = false) {
		$path = $this->readPath($name);
		if($path === false){ $this->errmsg = 'File not found'; return false; }
		$length = filesize($path);
		$start = is_array($range) ? max(0, intval($range[0])) : 0;
		$end = is_array($range) ? min($length - 1, intval($range[1])) : $length - 1;
		if($end < $start) return false;
		$read_buffer = 1024 * 200;
		$handle = fopen($path, 'rb');
		if($handle === false){ $this->errmsg = 'Unable to read file'; return false; }
		if($start > 0) fseek($handle, $start, 0);
		$cur = $start;
		while(!feof($handle) && $cur <= $end) {
			echo fread($handle, min($read_buffer, ($end - $cur) + 1));
			$cur += $read_buffer;
			flush();
		}
		fclose($handle);
		return true;
	}

	public function upload($name, $tmpfile, $content_type = null) {
		return move_uploaded_file($tmpfile, $this->path.$name);
	}
	public function savefile($name, $tmpfile, $content_type = null) {
		return rename($tmpfile, $this->path.$name);
	}

	public function getinfo($name) {
		$path = $this->readPath($name);
		if($path === false) return false;
		$result['length'] = filesize($path);
		if(function_exists("finfo_open")){
			$finfo = finfo_open(FILEINFO_MIME_TYPE);
			$type = finfo_file($finfo, $path);
			finfo_close($finfo);
			$result['content-length'] = $type;
		}else $result['content-length'] = null;
		return $result;
	}

	public function delete($name) {
		$path = $this->readPath($name);
		return $path !== false && unlink($path);
	}
	public function getUploadParam($name, $filename, $max_file_size = 0){ return false; }
	public function getDownUrl($name, $filename, $content_type = null){ return false; }
}
