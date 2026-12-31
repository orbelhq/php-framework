<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications\Mail;

use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use OpenSSLCertificateSigningRequest;
use Orbel\Config\EmailSettings;
use Orbel\Http\Client\CallTime;
use Orbel\Http\Client\JobCalls;
use Orbel\Notifications\SmtpEmail;
use Orbel\Tests\Clock\MovingClock;
use RuntimeException;

/** Another program that takes one e-mail, with a certificate that only its own authority signed. */
final readonly class MailServer
{
    private const string CERTIFICATE = <<<'TEXT'
        [req]
        distinguished_name = name
        [name]
        [own]
        subjectAltName = IP:127.0.0.1
        basicConstraints = critical, CA:TRUE
        TEXT;

    private function __construct(private string $folder, private string $address, private Program $program) {}

    /**
     * @param string $kind `tls`, `starttls`, `clear` or `silent`
     * @param string $answer to this command
     */
    public static function start(string $kind, string $command = 'RCPT', string $answer = '250 fine'): self
    {
        $folder = sys_get_temp_dir() . '/mail-' . bin2hex(random_bytes(6));
        mkdir($folder);
        self::certify($folder);
        $settings = ['FOLDER' => $folder, 'KIND' => $kind, 'COMMAND' => $command, 'ANSWER' => $answer];
        $program = Program::start([__DIR__ . '/server.php'], $settings);

        return new self($folder, $program->line(), $program);
    }

    private static function certify(string $folder): void
    {
        file_put_contents("{$folder}/openssl.cnf", self::CERTIFICATE);
        $options = ['config' => "{$folder}/openssl.cnf", 'x509_extensions' => 'own', 'private_key_bits' => 2_048];
        $key = openssl_pkey_new($options);
        $key instanceof OpenSSLAsymmetricKey || throw new RuntimeException('No key.');
        $signer = $key;
        $asked = openssl_csr_new(['commonName' => 'mail'], $signer, $options);
        $asked instanceof OpenSSLCertificateSigningRequest || throw new RuntimeException('No request.');
        $certificate = openssl_csr_sign($asked, null, $key, 1, $options);
        $certificate instanceof OpenSSLCertificate || throw new RuntimeException('No certificate.');
        openssl_x509_export_to_file($certificate, "{$folder}/authority.pem");
        openssl_pkey_export_to_file($key, "{$folder}/key.pem");
    }

    public static function client(string $url, CallTime $time, JobCalls $jobCalls): SmtpEmail
    {
        $address = (string) preg_replace('#.*(@|//)#', '', $url);

        return new SmtpEmail(
            EmailSettings::of($url, 'shop@example.com'),
            [$address],
            $time,
            $jobCalls,
            new MovingClock(),
        );
    }

    /** @param string $signIn the user and the password, as a URL writes them */
    public function url(string $scheme, string $signIn = 'shop:p%40ss@'): string
    {
        return "{$scheme}://{$signIn}{$this->address}";
    }

    /** @return string what becomes of an e-mail, sent by a program that trusts this authority */
    public function receive(string $scheme, string $signIn = 'shop:p%40ss@'): string
    {
        $arguments = ['-d', "curl.cainfo={$this->folder}/authority.pem", __DIR__ . '/send.php'];

        $settings = ['EMAIL_URL' => $this->url($scheme, $signIn), 'ALL_PROXY' => 'http://127.0.0.1:1'];

        return Program::start($arguments, $settings)->rest();
    }

    /** @return string each command, once the connection is over */
    public function received(): string
    {
        return $this->program->rest();
    }
}
