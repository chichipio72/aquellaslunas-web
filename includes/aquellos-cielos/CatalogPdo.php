<?php
declare(strict_types=1);
namespace AquellosCielos\Client;
/** PDO-compatible scientific read transport, without cross-account database credentials. */
final class CatalogPdo extends \PDO
{
    private mixed $handle=null;
    public function __construct(private string $origin,private ?string $resolveIp=null,private ?\Closure $transport=null) {
        if(!str_starts_with($origin,'https://'))throw new \InvalidArgumentException('Verified HTTPS origin required.');
    }
    public function prepare(string $query,array $options=[]): \PDOStatement|false {return new CatalogStatement($this,$query);}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): \PDOStatement|false {$statement=$this->prepare($query);if($fetchMode!==null)$statement->setFetchMode($fetchMode,...$fetchModeArgs);$statement->execute();return $statement;}
    public function exec(string $statement): int|false {if(preg_match('/^SET\s+(?:SESSION\s+)?(?:collation_connection\s*=\s*\x27utf8mb4_unicode_ci\x27|time_zone\s*=\s*\x27\+00:00\x27|TRANSACTION READ ONLY)\s*$/i',$statement))return 0;throw new \RuntimeException('Catalog transport permits no writes.');}
    public function getAttribute(int $attribute):mixed{return match($attribute){\PDO::ATTR_DRIVER_NAME=>'mysql',\PDO::ATTR_DEFAULT_FETCH_MODE=>\PDO::FETCH_ASSOC,\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION,default=>throw new \RuntimeException('Unsupported transport attribute.')};}
    public function executeRead(string $sql,array $parameters):array{
        if($this->transport!==null)return ($this->transport)($sql,$parameters);
        if(!function_exists('curl_init'))throw new \RuntimeException('Scientific transport requires the verified hosting curl extension.');
        $this->handle??=curl_init();$options=[CURLOPT_USERAGENT=>'AquellosCielos-CatalogClient/1.0',CURLOPT_URL=>rtrim($this->origin,'/').'/api/v1/catalog-query.php',CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode(['sql'=>$sql,'parameters'=>$parameters],JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_1_1];
        if($this->resolveIp!==null){$host=parse_url($this->origin,PHP_URL_HOST);$options[CURLOPT_RESOLVE]=[$host.':443:'.$this->resolveIp];}
        curl_setopt_array($this->handle,$options);$raw=curl_exec($this->handle);$status=curl_getinfo($this->handle,CURLINFO_RESPONSE_CODE);
        if(!is_string($raw)||$status!==200)throw new \RuntimeException('Scientific catalog transport failed: HTTP '.$status.', curl '.curl_errno($this->handle).'.');$response=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if(($response['version']??null)!==1||!is_array($response['rows']??null))throw new \RuntimeException('Invalid scientific transport response.');return $response;
    }
    public function __destruct(){if($this->handle!==null)curl_close($this->handle);}
}
final class CatalogStatement extends \PDOStatement
{
    private array $rows=[];private int $cursor=0;private array $bound=[];private int $columns=0;private int $mode=\PDO::FETCH_ASSOC;private array $modeArguments=[];
    public function __construct(private CatalogPdo $connection,private string $sql){}
    public function execute(?array $params=null):bool{$response=$this->connection->executeRead($this->sql,$params??$this->bound);$this->rows=$response['rows'];$this->columns=$response['columns'];$this->cursor=0;return true;}
    public function bindValue(string|int $param,mixed $value,int $type=\PDO::PARAM_STR):bool{$this->bound[is_int($param)?$param-1:ltrim($param,':')]=$value;return true;}
    public function setFetchMode(int $mode,mixed ...$args):true{$this->mode=$mode;$this->modeArguments=$args;return true;}
    public function fetch(int $mode=\PDO::FETCH_DEFAULT,int $cursorOrientation=\PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed{
        if($cursorOrientation!==\PDO::FETCH_ORI_NEXT)throw new \RuntimeException('Only forward scientific cursors are supported.');
        if(!isset($this->rows[$this->cursor]))return false;$row=$this->rows[$this->cursor++];$mode=$mode===\PDO::FETCH_DEFAULT?$this->mode:$mode;
        return match($mode){\PDO::FETCH_ASSOC=>$row,\PDO::FETCH_NUM=>array_values($row),\PDO::FETCH_BOTH=>$row+array_values($row),\PDO::FETCH_OBJ=>(object)$row,default=>throw new \RuntimeException('Unsupported scientific fetch mode.')};
    }
    public function fetchAll(int $mode=\PDO::FETCH_DEFAULT,mixed ...$args):array{$result=[];$mode=$mode===\PDO::FETCH_DEFAULT?$this->mode:$mode;while(($row=$this->fetch(\PDO::FETCH_ASSOC))!==false){$values=array_values($row);$result[]=match($mode){\PDO::FETCH_COLUMN=>$values[$args[0]??0]??null,\PDO::FETCH_ASSOC=>$row,\PDO::FETCH_NUM=>$values,\PDO::FETCH_BOTH=>$row+$values,\PDO::FETCH_OBJ=>(object)$row,default=>throw new \RuntimeException('Unsupported scientific fetch mode.')};}return $result;}
    public function fetchColumn(int $column=0):mixed{$row=$this->fetch(\PDO::FETCH_NUM);return $row===false?false:($row[$column]??null);}
    public function rowCount():int{return count($this->rows);}
    public function columnCount():int{return $this->columns;}
    public function closeCursor():bool{$this->cursor=count($this->rows);return true;}
    public function getIterator():\Iterator{while(($row=$this->fetch())!==false)yield $row;}
}
