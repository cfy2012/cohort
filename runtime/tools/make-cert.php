<?php
/**
 * 生成自签证书给 Caddy 用。
 * 用法：php make-cert.php <cert.pem> <key.pem> [ip]
 * 刻意不装进系统信任库：学生首次访问点一次"继续访问"就行。
 */
if ($argc < 3) {
    fwrite(STDERR, "usage: make-cert.php cert.pem key.pem [ip]\n");
    exit(1);
}
$certFile = $argv[1];
$keyFile  = $argv[2];
$ip       = $argv[3] ?? '127.0.0.1';

$dir = dirname($certFile);
if (!is_dir($dir)) @mkdir($dir, 0777, true);

$cnf = tempnam(sys_get_temp_dir(), 'cohort-openssl-');
$cfg = "[req]\n"
     . "distinguished_name = dn\n"
     . "x509_extensions = v3_req\n"
     . "prompt = no\n"
     . "[dn]\n"
     . "C = CN\n"
     . "O = Cohort Classroom\n"
     . "CN = cohort.local\n"
     . "[v3_req]\n"
     . "subjectAltName = @alt\n"
     . "basicConstraints = CA:FALSE\n"
     . "keyUsage = digitalSignature, keyEncipherment\n"
     . "extendedKeyUsage = serverAuth\n"
     . "[alt]\n"
     . "DNS.1 = localhost\n"
     . "DNS.2 = cohort.local\n"
     . "IP.1 = 127.0.0.1\n"
     . "IP.2 = {$ip}\n";
file_put_contents($cnf, $cfg);

$key = openssl_pkey_new([
    'private_key_bits' => 2048,
    'private_key_type' => OPENSSL_KEYTYPE_RSA,
    'config' => $cnf,
]);
if (!$key) { fwrite(STDERR, "key failed: " . openssl_error_string() . "\n"); @unlink($cnf); exit(2); }

$csr  = openssl_csr_new(['commonName' => 'cohort.local'], $key, ['config' => $cnf, 'digest_alg' => 'sha256']);
if (!$csr) { fwrite(STDERR, "csr failed: " . openssl_error_string() . "\n"); @unlink($cnf); exit(3); }

$x509 = openssl_csr_sign($csr, null, $key, 825, ['config' => $cnf, 'digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
if (!$x509) { fwrite(STDERR, "sign failed: " . openssl_error_string() . "\n"); @unlink($cnf); exit(4); }

openssl_x509_export($x509, $certPem);
openssl_pkey_export($key, $keyPem, null, ['config' => $cnf]);
@unlink($cnf);

file_put_contents($certFile, $certPem);
file_put_contents($keyFile, $keyPem);
@chmod($keyFile, 0600);
echo "ok\n";
