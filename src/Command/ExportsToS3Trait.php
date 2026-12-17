<?php

namespace AppBundle\Command;

use Aws\S3\S3Client;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\Filesystem;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

/**
 * Where the analytics exports write to (--target, an s3:// or file:// URL) and
 * how they get there. Shared by the watermark-based exports (orders, tasks)
 * and the snapshot-based ones (shifts).
 */
trait ExportsToS3Trait
{
    protected function addTargetOptions(Command $cmd): void
    {
        $cmd
            ->addOption(
                'target', 't',
                InputOption::VALUE_REQUIRED,
                'Target directory'
            )
            // Credentials default to the environment so that callers do not have
            // to put them on the command line, where they leak into "ps" output
            // and into the command string this app logs when a command fails.
            ->addOption(
                's3-access-key', null,
                InputOption::VALUE_REQUIRED,
                'S3 access key (defaults to COOPCYCLE_S3_ACCESS_KEY)',
                $_SERVER['COOPCYCLE_S3_ACCESS_KEY'] ?? $_ENV['COOPCYCLE_S3_ACCESS_KEY'] ?? null
            )
            ->addOption(
                's3-secret-key', null,
                InputOption::VALUE_REQUIRED,
                'S3 secret key (defaults to COOPCYCLE_S3_SECRET_KEY)',
                $_SERVER['COOPCYCLE_S3_SECRET_KEY'] ?? $_ENV['COOPCYCLE_S3_SECRET_KEY'] ?? null
            )
            ->addOption('unsecure', null, InputOption::VALUE_NONE);
    }

    /**
     * @return array{0: string, 1: array<mixed>}
     */
    protected function resolveTarget(InputInterface $input): array
    {
        [$target, $options] = $this->parseTarget(
            $input->getOption('target'),
            $input->getOption('unsecure')
        );

        // Fail before doing any work rather than exporting every day in the
        // period and getting a 403 on each PutObject.
        if ('s3' === $target
            && (empty($input->getOption('s3-access-key')) || empty($input->getOption('s3-secret-key')))) {
            throw new \InvalidArgumentException(
                'Missing S3 credentials: pass --s3-access-key/--s3-secret-key or set COOPCYCLE_S3_ACCESS_KEY/COOPCYCLE_S3_SECRET_KEY.'
            );
        }

        return [$target, $options];
    }

    /**
     * Writes one file, either to S3 or below a local directory.
     *
     * @param array<mixed> $options as returned by parseTarget()
     */
    protected function writeToTarget(
        InputInterface $input,
        string $target,
        array $options,
        string $path,
        string $contents
    ): void
    {
        switch ($target) {
            case 's3':
                $this->pushToS3(
                    $path,
                    $contents,
                    $options,
                    $input->getOption('s3-access-key'),
                    $input->getOption('s3-secret-key')
                );
                break;

            case 'file':
                $file = rtrim($options['path'], '/') . '/' . $path;
                if (!is_dir(dirname($file))) {
                    mkdir(dirname($file), 0777, true);
                }
                file_put_contents($file, $contents);
                break;
        }
    }

    /**
     * @return array<mixed>
     */
    protected function parseTarget(string $target, bool $unsecure = false): array
    {
        $parsed = parse_url($target);
        if (!$parsed) {
            throw new \Exception('Invalid target');
        }
        switch (strtolower($parsed['scheme'])) {
            case 's3':
                $_path = explode('/', ltrim($parsed['path'], '/'));
                $parsed['bucket'] = $_path[0];
                unset($_path[0]);
                $parsed['path'] = implode('/', $_path);
                return [
                    's3',
                    [
                        'endpoint' => sprintf('%s://%s',
                            $unsecure ? 'http' : 'https',
                            implode(':', array_filter(
                                [$parsed['host'], $parsed['port'] ?? null]
                            ))),
                        'bucket' => $parsed['bucket'],
                        'key' => $parsed['path']
                    ]
                ];
            case 'file':
                return [
                    'file', [ 'path' => $parsed['path'] ]
                ];
            default:
                throw new \Exception('Unsupported scheme');
        }
    }

    /**
     * @param array{endpoint: string, bucket: string, key: string} $options
     */
    protected function pushToS3(
        string $location,
        string $contents,
        array $options,
        string $accessKey,
        string $secretKey,
        bool   $pathStyle = true
    ): void {
        $client = new S3Client([
            'endpoint' => $options['endpoint'],
            'use_path_style_endpoint' => $pathStyle,
            'region' => 'fr-fr',
            'credentials' => [
                'key' => $accessKey,
                'secret' => $secretKey
            ]
        ]);

        $adapter = new AwsS3V3Adapter($client, $options['bucket']);
        $filesystem = new Filesystem($adapter);
        $filesystem->write($location, $contents);
    }
}
