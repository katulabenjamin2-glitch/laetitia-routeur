<?php
final class Discovery {
    public static function cidrHosts(string $cidr): array {
        if (!preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})\/(\d{1,2})$/', $cidr, $m)) throw new InvalidArgumentException('CIDR IPv4 invalide. Exemple : 192.168.88.0/24');
        $ip = ip2long($m[1]); $bits = (int)$m[2];
        if ($ip === false || $bits < 24 || $bits > 30) throw new InvalidArgumentException('Plage autorisée : /24 à /30.');
        $mask = (-1 << (32-$bits)) & 0xffffffff;
        $network = $ip & $mask; $broadcast = $network | (~$mask & 0xffffffff);
        $hosts = [];
        for ($i=$network+1; $i<$broadcast; $i++) $hosts[] = long2ip($i);
        return $hosts;
    }
    public static function scan(string $cidr, float $timeout=0.12): array {
        $found = [];
        foreach (self::cidrHosts($cidr) as $ip) {
            foreach ([8728,8729] as $port) {
                $errno=0; $err='';
                $ctx = $port === 8729 ? stream_context_create(['ssl'=>['verify_peer'=>false,'verify_peer_name'=>false]]) : stream_context_create();
                $scheme = $port === 8729 ? 'tls' : 'tcp';
                $s = @stream_socket_client("$scheme://$ip:$port", $errno, $err, $timeout, STREAM_CLIENT_CONNECT, $ctx);
                if ($s) {
                    fclose($s);
                    $found[] = ['ip'=>$ip,'port'=>$port,'transport'=>$port===8729?'API-SSL':'API','status'=>'Port accessible — authentification requise'];
                    break;
                }
            }
        }
        return $found;
    }
}
