<?php
/**
 * Client RouterOS API compatible PHP 7.4.
 * Usage: login(), command('/path', ['=key=value']), close().
 */
final class RouterOSClient {
    private $socket;
    private $timeout;
    public function __construct(string $host, int $port=8728, int $timeout=5, bool $tls=false) {
        $this->timeout = $timeout;
        $scheme = $tls ? 'tls' : 'tcp';
        $opts = $tls ? ['ssl'=>['verify_peer'=>false,'verify_peer_name'=>false,'allow_self_signed'=>true]] : [];
        $ctx = stream_context_create($opts);
        $errno=0; $errstr='';
        $this->socket = @stream_socket_client("$scheme://$host:$port", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$this->socket) throw new RuntimeException("Connexion impossible ($errno) : $errstr");
        stream_set_timeout($this->socket, $timeout);
    }
    private function starts(string $s, string $prefix): bool { return substr($s, 0, strlen($prefix)) === $prefix; }
    private function writeLen(int $n): string {
        if ($n < 0x80) return chr($n);
        if ($n < 0x4000) return chr(($n >> 8)|0x80).chr($n&255);
        if ($n < 0x200000) return chr(($n >> 16)|0xC0).chr(($n >> 8)&255).chr($n&255);
        if ($n < 0x10000000) return chr(($n >> 24)|0xE0).chr(($n >> 16)&255).chr(($n >> 8)&255).chr($n&255);
        return chr(0xF0).pack('N',$n);
    }
    private function writeAll(string $data): void {
        $off=0; $len=strlen($data);
        while ($off<$len) {
            $n=fwrite($this->socket, substr($data,$off));
            if ($n===false || $n===0) throw new RuntimeException('Écriture interrompue vers RouterOS.');
            $off += $n;
        }
    }
    private function readExact(int $n): string {
        $out='';
        while (strlen($out)<$n) {
            $part=fread($this->socket,$n-strlen($out));
            if ($part===false || $part==='') {
                $meta=stream_get_meta_data($this->socket);
                throw new RuntimeException(!empty($meta['timed_out'])?'Délai de réponse RouterOS dépassé.':'Connexion RouterOS interrompue.');
            }
            $out.=$part;
        }
        return $out;
    }
    private function readLen(): int {
        $c=ord($this->readExact(1));
        if (($c&0x80)===0) return $c;
        if (($c&0xC0)===0x80) return (($c&0x3f)<<8)|ord($this->readExact(1));
        if (($c&0xE0)===0xC0) return (($c&0x1f)<<16)|(ord($this->readExact(1))<<8)|ord($this->readExact(1));
        if (($c&0xF0)===0xE0) return (($c&15)<<24)|(ord($this->readExact(1))<<16)|(ord($this->readExact(1))<<8)|ord($this->readExact(1));
        if ($c===0xF0) return unpack('N',$this->readExact(4))[1];
        throw new RuntimeException('Longueur API invalide.');
    }
    private function writeSentence(array $words): void {
        foreach ($words as $w) { $w=(string)$w; $this->writeAll($this->writeLen(strlen($w)).$w); }
        $this->writeAll(chr(0));
    }
    private function readSentence(): array {
        $words=[];
        while (true) { $n=$this->readLen(); if ($n===0) return $words; $words[]=$this->readExact($n); }
    }
    private function attr(array $sentence, string $key): ?string {
        foreach (array_slice($sentence,1) as $w) if ($this->starts($w,'='.$key.'=')) return substr($w,strlen($key)+2);
        return null;
    }
    private function trap(array $s): string { return $this->attr($s,'message') ?: ($this->attr($s,'category') ?: 'Commande RouterOS refusée.'); }
    public function login(string $user, string $password): void {
        $this->writeSentence(['/login','=name='.$user,'=password='.$password]);
        $r=$this->readSentence();
        if (($r[0]??'')==='!done') {
            $ret=$this->attr($r,'ret');
            if ($ret) {
                $challenge=hex2bin($ret);
                if ($challenge===false) throw new RuntimeException('Challenge RouterOS invalide.');
                $response='00'.md5(chr(0).$password.$challenge);
                $this->writeSentence(['/login','=name='.$user,'=response='.$response]);
                $r=$this->readSentence();
                if (($r[0]??'')!=='!done') throw new RuntimeException($this->trap($r));
            }
            return;
        }
        throw new RuntimeException($this->trap($r));
    }
    public function command(string $path, array $attributes=[]): array {
        $words=[$path];
        foreach ($attributes as $k=>$v) {
            if (is_int($k)) $words[]=(string)$v;
            else $words[]='='.$k.'='.$v;
        }
        $this->writeSentence($words);
        $rows=[];
        while (true) {
            $s=$this->readSentence(); $type=$s[0]??'';
            if ($type==='!re') {
                $row=[];
                foreach (array_slice($s,1) as $w) {
                    if ($this->starts($w,'=')) {
                        $p=strpos($w,'=',1);
                        if ($p!==false) $row[substr($w,1,$p-1)]=substr($w,$p+1);
                    }
                }
                $rows[]=$row;
            } elseif ($type==='!done') return $rows;
            elseif ($type==='!trap' || $type==='!fatal') throw new RuntimeException($this->trap($s));
        }
    }
    public function close(): void { if (is_resource($this->socket)) fclose($this->socket); }
    public function __destruct() { $this->close(); }
}
