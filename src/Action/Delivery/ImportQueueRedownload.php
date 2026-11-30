<?php

namespace AppBundle\Action\Delivery;

use AppBundle\Entity\Delivery\ImportQueue;
use AppBundle\Spreadsheet\DeliverySpreadsheetParser;
use League\Csv\Writer;
use League\Flysystem\Filesystem;
use Oneup\UploaderBundle\Uploader\File\FlysystemFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class ImportQueueRedownload
{
    public function __construct(
        private Filesystem $deliveryImportsFilesystem,
        private DeliverySpreadsheetParser $spreadsheetParser)
    {}

    public function __invoke(ImportQueue $data)
    {
        $file = new FlysystemFile($data->getFilename(), $this->deliveryImportsFilesystem);

        // The whole file: it is imported whole or not at all, a failed import saved none of its rows
        $rawData = $this->spreadsheetParser->toRawData($file);

        $csv = Writer::createFromString();

        $csv->insertAll($rawData);

        $response = new Response($csv->toString());
        $response->headers->add(['Content-Type' => 'text/csv']);

        return $response;
    }
}
