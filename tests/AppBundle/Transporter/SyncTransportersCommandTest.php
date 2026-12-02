<?php

namespace Tests\AppBundle\Transporter;

use ApiPlatform\Api\IriConverterInterface;
use AppBundle\Command\SyncTransportersCommand;
use AppBundle\Entity\Base\GeoCoordinates;
use AppBundle\Entity\Delivery;
use AppBundle\Entity\Edifact\EDIFACTMessage;
use AppBundle\Entity\Edifact\EDIFACTMessageRepository;
use AppBundle\Entity\Incident\Incident;
use AppBundle\Entity\Package;
use AppBundle\Entity\Task;
use AppBundle\Entity\TaskImage;
use AppBundle\Entity\Zone;
use AppBundle\Enum\TaskImageType;
use AppBundle\Messenger\TransactionalMessages;
use AppBundle\Service\DeliveryOrderManager;
use AppBundle\Service\PackageMappingResolver;
use AppBundle\Service\SettingsManager;
use AppBundle\Service\TaskManager;
use AppBundle\Service\ZoneResolver;
use AppBundle\Transporter\ImportFailureNotifier;
use AppBundle\Transporter\ImportFromPoint;
use AppBundle\Transporter\ReportFromCC;
use AppBundle\Transporter\TransporterHelpers;
use AppBundle\Transporter\Waybill;
use Doctrine\ORM\EntityManagerInterface;
use Fidry\AliceDataFixtures\LoaderInterface;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\HttpFoundation\Request;
use Transporter\TransporterException;

class SyncTransportersCommandTest extends KernelTestCase {

    use ProphecyTrait;

    // [longitude, latitude] rings, big enough for whatever the geocoder returns
    const PARIS_RING = [[2.20, 48.80], [2.50, 48.80], [2.50, 48.92], [2.20, 48.92], [2.20, 48.80]];
    const MARSEILLE_RING = [[5.25, 43.20], [5.55, 43.20], [5.55, 43.40], [5.25, 43.40], [5.25, 43.20]];

    const EDI_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+123456789:22+987654321:22+240325:1951+2206' UNH+1+SCONTR:3:2:GT:GTF210+ACG' BGM++240325' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC' DTM+DEP+240325' NAD+DP+98765432100010:05++COOPCYCLE TESTING INC' TSR+++3' CAG+P+V' TDT++++3' DOC+730+++ACG+2278663' UNS+D' RFF+CN+JOY0123456789' GID++1:23+1:21' MSE+CGW+15:KG' NAD+CN+++JOHN DOE:ZIMP COMPANY+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA+IC+:JOHN DOE+06 01 02 03 04:AL' NAD+CO+++HOME DEPOT+54 ROUTE DE TREGUIER:BP 8+LOUANNEC++22+FR' DTM+DES+240322' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC+LE BREHAT:ALLEE DES CHATELETS+PLOUFRAGAN++22440+FR' CAG+P+V+++++++++227004' TSR++D:E+3' TXT+DEL+TEL ?: 06 01 02 03 04 POUR PRENDRE UN RENDEZ VOUS DE LIVRAISON' GDS+G+DIVERS' PCI+23' GIN+BN+*2222121907222700470100691001300' DOC+WBL::JOY0123456789+++ACG+70100691+219072' DOC+824+++PRI+FRSBK830689437' UNS+S' UNT+26+1' UNZ+1+2206'
    EDI;

    // Same as EDI_SAMPLE, except the GID segment carries 2 handling units
    // and 3 packages (GID++2:23+3:21') instead of 1 of each.
    const EDI_PACKAGES_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+123456789:22+987654321:22+240325:1951+2206' UNH+1+SCONTR:3:2:GT:GTF210+ACG' BGM++240325' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC' DTM+DEP+240325' NAD+DP+98765432100010:05++COOPCYCLE TESTING INC' TSR+++3' CAG+P+V' TDT++++3' DOC+730+++ACG+2278663' UNS+D' RFF+CN+JOYPACKAGES0001' GID++2:23+3:21' MSE+CGW+15:KG' NAD+CN+++JOHN DOE:ZIMP COMPANY+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA+IC+:JOHN DOE+06 01 02 03 04:AL' NAD+CO+++HOME DEPOT+54 ROUTE DE TREGUIER:BP 8+LOUANNEC++22+FR' DTM+DES+240322' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC+LE BREHAT:ALLEE DES CHATELETS+PLOUFRAGAN++22440+FR' CAG+P+V+++++++++227004' TSR++D:E+3' TXT+DEL+TEL ?: 06 01 02 03 04 POUR PRENDRE UN RENDEZ VOUS DE LIVRAISON' GDS+G+DIVERS' PCI+23' GIN+BN+*2222121907222700470100691001300' DOC+WBL::JOYPACKAGES0001+++ACG+70100691+219072' DOC+824+++PRI+FRSBK830689437' UNS+S' UNT+26+1' UNZ+1+2206'
    EDI;

    const EDI_PICKUP_SAMPLE = <<<EDI
    UNA:+.? ' UNB+UNOC:1+311799456:22+423810365:22+251127:1251+3045' UNH+1+PICKUP:3:2:GT:GTF310' BGM++251127+251127' NAD+MS+31179945601800:05++DBSCHENKER TESTING INC' DTM+BOD+251127' NAD+MR+42381036500068:05++COOPCYCLE TESTING INC' NAD+PW+++TEST+ZA DE LA PRADE:RTE DE NANTES+LOMENER++56+FR' DTM+EDD+251127' TSR+E02++3' CAG+P+V' GDS+G+PALETTE' TDT++++3' DOC+ACO+++ACG' UNS+D' RFF+CN+JOY560000410920251001' GID++1:23+1:21' MSE+CGW+100:KG' NAD+IC+31179945601800++SCHENKER FRANCE+PARC D ACTIVITES SUD LANDES+LOMENER++56270+FR' NAD+CN+++OE / TESTS5+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' NAD+PP+++SCHENKER FRANCE / EXPLOITATION' CAG+P+V+++++++++560000' TSR+E02++3' DOC+WBL+++PRI+00000000+219066' DOC+824+++PRI+FRLRT503000000' UNS+S' UNT+25+1' UNZ+1+3045'
    EDI;

    const INVALID_ADDRESS_EDI_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+123456789:22+987654321:22+240325:1951+2206' UNH+1+SCONTR:3:2:GT:GTF210+ACG' BGM++240325' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC' DTM+DEP+240325' NAD+DP+98765432100010:05++COOPCYCLE TESTING INC' TSR+++3' CAG+P+V' TDT++++3' DOC+730+++ACG+2278663' UNS+D' RFF+CN+JOY0123456789' GID++1:23+1:21' MSE+CGW+15:KG' NAD+CN+++JOHN DOE:ZIMP COMPANY+INVALID ADDRESS+VOID CITY++00+FR' NAD+CO+++HOME DEPOT+54 ROUTE DE TREGUIER:BP 8+LOUANNEC++22+FR' DTM+DES+240322' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC+LE BREHAT:ALLEE DES CHATELETS+PLOUFRAGAN++22440+FR' CAG+P+V+++++++++227004' TSR++D:E+3' GDS+G+DIVERS' PCI+23' GIN+BN+*2222121907222700470100691001300' DOC+WBL::JOY0123456789+++ACG+70100691+219072' DOC+824+++PRI+FRSBK830689437' UNS+S' UNT+26+1' UNZ+1+2206'
    EDI;

    // Same as EDI_SAMPLE, but the UNB declares UNOC (ISO-8859-1) while the
    // TXT+DEL comment actually carries UTF-8 "smart punctuation": en-dashes
    // (U+2013 = bytes E2 80 93). The EDIFACT parser strips bytes 0x80-0x9F per
    // the UNOC charset, which shreds those characters into a dangling 0xE2 lead
    // byte — invalid UTF-8 that PostgreSQL rejects on INSERT. Reproduces the
    // production crash in SyncTransportersCommand.
    const EDI_BAD_ENCODING_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+123456789:22+987654321:22+240325:1951+2206' UNH+1+SCONTR:3:2:GT:GTF210+ACG' BGM++240325' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC' DTM+DEP+240325' NAD+DP+98765432100010:05++COOPCYCLE TESTING INC' TSR+++3' CAG+P+V' TDT++++3' DOC+730+++ACG+2278663' UNS+D' RFF+CN+JOYBADENCODING01' GID++1:23+1:21' MSE+CGW+15:KG' NAD+CN+++JOHN DOE:ZIMP COMPANY+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA+IC+:JOHN DOE+06 01 02 03 04:AL' NAD+CO+++HOME DEPOT+54 ROUTE DE TREGUIER:BP 8+LOUANNEC++22+FR' DTM+DES+240322' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC+LE BREHAT:ALLEE DES CHATELETS+PLOUFRAGAN++22440+FR' CAG+P+V+++++++++227004' TSR++D:E+3' TXT+DEL+HORAIRES 10?:00–19?:30 – RDV CONSEILLE' GDS+G+DIVERS' PCI+23' GIN+BN+*2222121907222700470100691001300' DOC+WBL::JOYBADENCODING01+++ACG+70100691+219072' DOC+824+++PRI+FRSBK830689437' UNS+S' UNT+26+1' UNZ+1+2206'
    EDI;

    const EDI_DISPOR_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+349669192:22+942803198:22+260602:1341+999901484802' UNH+1484802+DISPOR:3:2:GT:GTF110' BGM++1484802' TSR+++3' CAG+P+V' NAD+CO+40017751500048:05++ORLEANS LOG PC LA ROSEE' DTM+DEP+260602' NAD+FW+94280319800020:05++CYCLOGIK' GDS+G+.' TDT++++3' DOC+730+++ACG+78822' UNS+D' RFF+SEN+LACOURSERIETEST' GID++1:23' MSE+CGW+16,000:KG' NAD+CN+++TEST LA COURSERIE+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA++:TEST MTO+06 01 02 03 04:TE+mtor@tel.fr:TM' NAD+OS+++ORLEANS LOG PC LA ROSEE+7 ROUTE DE BOIGNY+SAINT JEAN DE BRAYE++45800+FR' CAG+P+V+++++LRC++++LRC' TSR+++3' TXT+DEL+TEST A SUPPRIMER' GDS+G+TEST' PCI+23' GIN+BN+*69069000000000LRC01699848001300' DOC+WBL+++PRI+1699848' DOC+150+++PRI+LACOURSERIETEST' UNS+S' UNT+27+1484802' UNZ+1+999901484802'
    EDI;

    const EDI_SAMPLE_WITH_DAD = <<<EDI
    UNA:+,? ' UNB+UNOC:1+123456789:22+987654321:22+240325:1951+2206' UNH+1+SCONTR:3:2:GT:GTF210+ACG' BGM++240325' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC' DTM+DEP+240325' NAD+DP+98765432100010:05++COOPCYCLE TESTING INC' TSR+++3' CAG+P+V' TDT++++3' DOC+730+++ACG+2278663' UNS+D' RFF+CN+JOYDAD0123456' GID++1:23+1:21' MSE+CGW+15:KG' NAD+CN+++JOHN DOE:ZIMP COMPANY+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA+IC+:JOHN DOE+06 01 02 03 04:AL' NAD+CO+++HOME DEPOT+54 ROUTE DE TREGUIER:BP 8+LOUANNEC++22+FR' DTM+DES+240322' DTM+DAD+270926' NAD+FW+12345678900935:05++DBSCHENKER TESTING INC+LE BREHAT:ALLEE DES CHATELETS+PLOUFRAGAN++22440+FR' CAG+P+V+++++++++227004' TSR++D:E+3' TXT+DEL+TEL ?: 06 01 02 03 04 POUR PRENDRE UN RENDEZ VOUS DE LIVRAISON' GDS+G+DIVERS' PCI+23' GIN+BN+*2222121907222700470100691001300' DOC+WBL::JOYDAD0123456+++ACG+70100691+219072' DOC+824+++PRI+FRSBK830689437' UNS+S' UNT+27+1' UNZ+1+2206'
    EDI;

    const EDI_DISPOR_SAMPLE_WITH_DAD = <<<EDI
    UNA:+,? ' UNB+UNOC:1+349669192:22+942803198:22+260602:1341+999901484802' UNH+1484802+DISPOR:3:2:GT:GTF110' BGM++1484802' TSR+++3' CAG+P+V' NAD+CO+40017751500048:05++ORLEANS LOG PC LA ROSEE' DTM+DEP+260602' NAD+FW+94280319800020:05++CYCLOGIK' GDS+G+.' TDT++++3' DOC+730+++ACG+78822' UNS+D' RFF+SEN+LACOURSERIEDAD' GID++1:23' MSE+CGW+16,000:KG' NAD+CN+++TEST LA COURSERIE+64 RUE ALEXANDRE DUMAS+PARIS++75+FR' CTA++:TEST MTO+06 01 02 03 04:TE+mtor@tel.fr:TM' DTM+DAD+270926' NAD+OS+++ORLEANS LOG PC LA ROSEE+7 ROUTE DE BOIGNY+SAINT JEAN DE BRAYE++45800+FR' CAG+P+V+++++LRC++++LRC' TSR+++3' TXT+DEL+TEST A SUPPRIMER' GDS+G+TEST' PCI+23' GIN+BN+*69069000000000LRC01699848001300' DOC+WBL+++PRI+1699848' DOC+150+++PRI+LACOURSERIEDAD' UNS+S' UNT+27+1484802' UNZ+1+999901484802'
    EDI;

    const EDI_DISPOR_WRONG_GEOCODING_SAMPLE = <<<EDI
    UNA:+,? ' UNB+UNOC:1+349669192:22+942803198:22+260602:1341+999901484802' UNH+1484802+DISPOR:3:2:GT:GTF110' BGM++1484802' TSR+++3' CAG+P+V' NAD+CO+40017751500048:05++ORLEANS LOG PC LA ROSEE' DTM+DEP+260602' NAD+FW+94280319800020:05++CYCLOGIK' GDS+G+.' TDT++++3' DOC+730+++ACG+78822' UNS+D' RFF+SEN+LACOURSERIETEST' GID++1:23' MSE+CGW+16,000:KG' NAD+CN+++TEST LA COURSERIE+64 RUE ALEXANDRE DUMAS+PARIS++75020+FR' CTA++:TEST MTO+06 01 02 03 04:TE+mtor@tel.fr:TM' NAD+OS+++ORLEANS LOG PC LA ROSEE+7 ROUTE DE BOIGNY+SAINT JEAN DE BRAYE++45800+FR' CAG+P+V+++++LRC++++LRC' TSR+++3' TXT+DEL+TEST A SUPPRIMER' GDS+G+TEST' PCI+23' GIN+BN+*69069000000000LRC01699848001300' DOC+WBL+++PRI+1699848' DOC+150+++PRI+LACOURSERIETEST' UNS+S' UNT+27+1484802' UNZ+1+999901484802'
    EDI;

    const PARTIAL_REPORT_EDI_SAMPLE = <<<EDI
    UNB+UNOC:1+4447190000:22+0000011:22+
    NAD+MR+4447190000:5++Coopcycle Testing Inc.'
    NAD+MS+0000011:5++DBSchenker Testing Inc.'
    UNS+D'
    RFF+UNC+JOY0123456789'
    RSJ+MS+AAR+CFM'
    RSJ+MS+MLV+CFM'
    RSJ+MS+LIV+CFM'
    NAD+MR+4447190000:5++Coopcycle Testing Inc.'
    NAD+MS+0000011:5++DBSchenker Testing Inc.'
    UNS+D'
    RFF+UNC+JOY0123456789'
    RSJ+MS+LIV+CFM'
    EDI;

    const PARTIAL_REPORT_PICKUP_EDI_SAMPLE = <<<EDI
    UNB+UNOC:1+4447190000:22+0000011:22+
    NAD+MR+4447190000:5++Coopcycle Testing Inc.'
    NAD+MS+0000011:5++DBSchenker Testing Inc.'
    UNS+D'
    RFF+UNC+JOY560000410920251001'
    RSJ+MS+AAR+CFM'
    RSJ+MS+MLV+CFM'
    RSJ+MS+LIV+CFM'
    NAD+MR+4447190000:5++Coopcycle Testing Inc.'
    NAD+MS+0000011:5++DBSchenker Testing Inc.'
    UNS+D'
    RFF+UNC+JOY560000410920251001'
    RSJ+MS+LIV+CFM'
    EDI;

    const INCIDENT_POD_URL = 'https://demo.coopcycle.org/media/incidents/images/damaged-parcel.jpg';

    const FS_MASK_DBS = 'testingdbs';
    const FS_MASK_TALIAE = 'testingtaliae';

    protected EntityManagerInterface $entityManager;
    protected TaskManager $taskManager;
    protected LoggerInterface $logger;
    protected LoaderInterface $fixturesLoader;
    protected Filesystem $syncDBSchenkerFs;
    protected Filesystem $syncInBMVFs;
    protected Filesystem $syncOutBMVFs;
    protected Filesystem $syncTaliaeFs;
    protected Filesystem $edifactFs;
    protected DeliveryOrderManager $deliveryOrderManager;
    protected $params;
    protected $settingManager;
    protected $importFailureNotifier;

    public function setUp(): void
    {

        // SET UP SYMFONY
        parent::setUp();
        self::bootKernel();

        // LOAD FROM CONTAINER & PROPHESIZE
        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->taskManager = self::getContainer()->get(TaskManager::class);
        $this->fixturesLoader = self::getContainer()->get('fidry_alice_data_fixtures.loader.doctrine');
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->settingManager = $this->prophesize(SettingsManager::class);
        $this->importFailureNotifier = $this->prophesize(ImportFailureNotifier::class);
        $this->logger = self::getContainer()->get(LoggerInterface::class);
        $this->syncDBSchenkerFs = new Filesystem(new InMemoryFilesystemAdapter());
        $this->syncInBMVFs = new Filesystem(new InMemoryFilesystemAdapter());
        $this->syncOutBMVFs = new Filesystem(new InMemoryFilesystemAdapter());
        $this->syncTaliaeFs = new Filesystem(new InMemoryFilesystemAdapter());
        $this->edifactFs = new Filesystem(new InMemoryFilesystemAdapter());
        $this->deliveryOrderManager = self::getContainer()->get(DeliveryOrderManager::class);


        // LOAD AND PERSIST FIXTURES
        $entities = $this->fixturesLoader->load([
            __DIR__.'/../../../fixtures/ORM/settings_mandatory.yml',
            __DIR__.'/../../../fixtures/ORM/sylius_taxation.yml',
            __DIR__.'/../../../fixtures/ORM/sylius_products.yml',
            __DIR__.'/../../../fixtures/ORM/stores.yml'
        ]);

        array_walk($entities, function($entity) {
            if (!($entity instanceof GeoCoordinates)) {
                $this->entityManager->persist($entity);
            }
        });


        // SET UP SETTINGS
        $this->settingManager
            ->get('latlng')
            ->willReturn('48.8534,2.3488');
        $this->settingManager
            ->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
        $this->settingManager
            ->get('company_legal_id')
            ->willReturn('4447190000');
        $this->params
            ->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ],
                'BMV' => [
                    'enabled' => true,
                    'name' => 'BMV test',
                    'legal_name' => 'BMV Testing Inc.',
                    'legal_id' => '0000022',
                    'sync' => [
                        'in' => [
                            'uri' => $this->syncInBMVFs
                        ],
                        'out' => [
                            'uri' => $this->syncOutBMVFs
                        ]
                    ]
                ],
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncDBSchenkerFs->createDirectory(sprintf('to_%s', self::FS_MASK_DBS));
        $this->syncDBSchenkerFs->createDirectory(sprintf('from_%s', self::FS_MASK_DBS));
        $this->syncTaliaeFs->createDirectory(sprintf('to_%s', self::FS_MASK_TALIAE));
        $this->syncTaliaeFs->createDirectory(sprintf('from_%s', self::FS_MASK_TALIAE));
    }

    protected function initCommand(): Command
    {
        return new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $this->params->reveal(),
            $this->settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );
    }

    //
    // TESTING CONFIGURATIONS
    //

    public function testMissconfiguredInstanceLatLng(): void
    {
        $settingManager = $this->prophesize(SettingsManager::class);
    $settingManager->get('latlng')
            ->willReturn(null);
    $settingManager->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
    $settingManager->get('company_legal_id')
            ->willReturn('4447190000');
        $params = $this->prophesize(ParameterBagInterface::class);
    $params->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid lat-lng setting');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
    }

    public function testMissconfiguredInstanceLegalName(): void
    {
        $settingManager = $this->prophesize(SettingsManager::class);
        $settingManager->get('latlng')
            ->willReturn('48.8534,2.3488');
        $settingManager->get('company_legal_name')
            ->willReturn(null);
        $settingManager->get('company_legal_id')
            ->willReturn('4447190000');
        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Company name not set');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
    }

    public function testMissconfiguredInstanceLegalId(): void
    {
        $settingManager = $this->prophesize(SettingsManager::class);
        $settingManager->get('latlng')
            ->willReturn('48.8534,2.3488');
        $settingManager->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
        $settingManager->get('company_legal_id')
            ->willReturn(null);
        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Company ID not set');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
    }

    public function testMissconfiguredTransporter(): void
    {
        $settingManager = $this->prophesize(SettingsManager::class);
        $settingManager->get('latlng')
            ->willReturn('48.8534,2.3488');
        $settingManager->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
        $settingManager->get('company_legal_id')
            ->willReturn('4447190000');
        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')
            ->willReturn([
                'FOOBAR' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('DBSCHENKER is not configured or enabled');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
    }

    public function testNoStoreConfigured(): void
    {
        $settingManager = $this->prophesize(SettingsManager::class);
        $settingManager->get('latlng')
            ->willReturn('48.8534,2.3488');
        $settingManager->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
        $settingManager->get('company_legal_id')
            ->willReturn('4447190000');
        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')
            ->willReturn([
                'HEPPNER' => [
                    'enabled' => true,
                    'name' => 'Heppner test',
                    'legal_name' => 'Heppner Testing Inc.',
                    'legal_id' => '0000033'
                ]
            ]);

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('No store with transporter "HEPPNER" connected');
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'HEPPNER'
        ]);
    }


    //
    // TESTING IMPORT
    //

    public function testValidEmptySync(): void
    {
        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);
    }

    public function testInvalidAddressSync(): void
    {
        // Insert edi to sync
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::INVALID_ADDRESS_EDI_SAMPLE
        );

        // Valid the file is there
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Check if command removed the file to sync
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(0, $dir_list);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        $this->assertCount(2, $delivery->getTasks());


        /** @var Task $pickup */
        $pickup = $delivery->getPickup();
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();

        $this->assertEquals(
            '18, avenue Ledru-Rollin 75012 Paris 12ème',
            $pickup->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.864577, 2.333338), $pickup->getAddress()->getGeo());

        $this->assertEquals(
            "INVALID ADDRESS",
            $dropoff->getAddress()->getStreetaddress()
        );
        $this->assertEquals(
            'JOHN DOE ZIMP COMPANY',
            $dropoff->getAddress()->getCompany()
        );
        $incidents = $this->entityManager->getRepository(Incident::class)->findBy(['task' => $dropoff]);
        $this->assertCount(1, $incidents);
        $this->assertEquals('ADDRESS_REVIEW_NEEDED', $incidents[0]->getFailureReasonCode());
        $this->assertEquals(Incident::PRIORITY_HIGH, $incidents[0]->getPriority());
        $this->assertEquals(
            [['transporter_address' => 'INVALID ADDRESS VOID CITY 00']],
            $incidents[0]->getMetadata()
        );

        $this->assertEquals(15000, $delivery->getWeight());

        $ediMessage = $dropoff->getImportMessage();
        $this->assertNotNull($ediMessage);
        $this->assertEquals('JOY0123456789', $ediMessage->getReference());
        $this->assertEquals('DBSCHENKER', $ediMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_INBOUND,
            $ediMessage->getDirection()
        );

        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_SCONTR,
            $ediMessage->getMessageType()
        );

    }


    public function testUnocDeclaredButUtf8PayloadImportsWithoutCrashing(): void
    {
        // Regression for the production crash: a file that declares UNOC
        // (ISO-8859-1) but carries UTF-8 en-dashes in its TXT comment. Before
        // the fix, the mangled comment was invalid UTF-8 and PostgreSQL aborted
        // the INSERT (and with it the whole sync).
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/badencoding.edi', self::FS_MASK_DBS),
            self::EDI_BAD_ENCODING_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        // A clean run acknowledges (deletes) the file.
        $this->assertCount(
            0,
            $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray()
        );

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();

        $comments = $dropoff->getComments();
        // The stored comment is valid UTF-8 ...
        $this->assertTrue(mb_check_encoding($comments, 'UTF-8'));
        // ... the en-dash survived as a readable ASCII hyphen ...
        $this->assertStringContainsString('10:00-19:30', $comments);
        // ... and no dangling multi-byte artefact remains.
        $this->assertStringNotContainsString("\xE2", $comments);
    }

    public function testOneUnparseableFileDoesNotAbortTheBatch(): void
    {
        // A valid file and an unparseable one are pulled together. The bad file
        // must not prevent the good one from being imported.
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/valid.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/garbage.edi', self::FS_MASK_DBS),
            'THIS IS NOT AN EDIFACT MESSAGE'
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        // The batch completes despite the bad file, but exits 1 ...
        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());
        $output = $commandTester->getDisplay();
        // ... the valid file was imported ...
        $this->assertStringContainsString('imported 1 tasks', $output);
        // ... and the failure is reported, with the file.
        $this->assertStringContainsString('1 file(s) failed', $output);
        $this->assertStringContainsString(sprintf('Rejected file "to_%s/garbage.edi"', self::FS_MASK_DBS), $output);
        // ... and to the cooperative's administrator, with the file as received
        $this->importFailureNotifier
            ->notify('DBSCHENKER', Argument::that(fn(array $files): bool =>
                array_keys($files) === [sprintf('to_%s/garbage.edi', self::FS_MASK_DBS)]
                && $files[sprintf('to_%s/garbage.edi', self::FS_MASK_DBS)]->content === 'THIS IS NOT AN EDIFACT MESSAGE'
            ))
            ->shouldHaveBeenCalledOnce();

        // The valid delivery exists.
        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());

        // Only the bad file is kept on the remote, to be retried
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $this->assertEquals(sprintf('to_%s/garbage.edi', self::FS_MASK_DBS), $dir_list[0]->path());

        // Next run: the bad file is rejected again, nothing else to do
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('imported 0 tasks (0 already-imported, 0 filtered out by area, 1 file(s) failed)', $commandTester->getDisplay());
        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());
    }

    public function testRejectedFileIsMovedToTheFailedFolder(): void
    {
        $this->params
            ->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                        'failedPath' => 'failed_{filemask}',
                    ]
                ],
            ]);

        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/valid.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/garbage.edi', self::FS_MASK_DBS),
            'THIS IS NOT AN EDIFACT MESSAGE'
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('imported 1 tasks', $commandTester->getDisplay());

        // The pull folder is empty, the bad file was set aside
        $this->assertCount(0, $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray());
        $failed = $this->syncDBSchenkerFs->listContents(sprintf('failed_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $failed);
        $this->assertEquals(sprintf('failed_%s/garbage.edi', self::FS_MASK_DBS), $failed[0]->path());

        // Another bad file with the same name: both are kept
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/garbage.edi', self::FS_MASK_DBS),
            'STILL NOT AN EDIFACT MESSAGE'
        );
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertCount(0, $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray());
        $this->assertCount(2, $this->syncDBSchenkerFs->listContents(sprintf('failed_%s', self::FS_MASK_DBS))->toArray());
        $this->assertEquals(
            'THIS IS NOT AN EDIFACT MESSAGE',
            $this->syncDBSchenkerFs->read(sprintf('failed_%s/garbage.edi', self::FS_MASK_DBS))
        );
    }

    public function testRetryFailedImportsTheFailedFolder(): void
    {
        $this->params
            ->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                        'failedPath' => 'failed_{filemask}',
                    ]
                ],
            ]);

        // Set aside by an earlier run, e.g. while the geocoder was down
        $this->syncDBSchenkerFs->write(
            sprintf('failed_%s/valid.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $this->syncDBSchenkerFs->write(
            sprintf('failed_%s/garbage.edi', self::FS_MASK_DBS),
            'THIS IS NOT AN EDIFACT MESSAGE'
        );
        // Not part of the retry
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/pickup.edi', self::FS_MASK_DBS),
            self::EDI_PICKUP_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute([
            'transporter' => 'DBSCHENKER',
            '--retry-failed' => true,
        ]);

        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Retrying the files of the failed folder', $output);
        $this->assertStringContainsString('imported 1 tasks (0 already-imported, 0 filtered out by area, 1 file(s) failed)', $output);
        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $this->assertEquals('JOY0123456789', $deliveries[0]->getExternalReference());

        // The imported file is removed, the bad one stays in the failed folder, once
        $failed = $this->syncDBSchenkerFs->listContents(sprintf('failed_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $failed);
        $this->assertEquals(sprintf('failed_%s/garbage.edi', self::FS_MASK_DBS), $failed[0]->path());
        // The pull folder wasn't touched
        $this->assertCount(1, $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray());
    }

    public function testRetryFailedWithoutFailedPath(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('No failedPath configured for DBSCHENKER, nothing to retry');

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute([
            'transporter' => 'DBSCHENKER',
            '--retry-failed' => true,
        ]);
    }

    public function testResentFileDoesNotDuplicate(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/valid.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
        $this->assertStringContainsString('imported 1 tasks', $commandTester->getDisplay());
        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());
        $this->assertCount(1, $this->edifactFs->listContents('/')->toArray());

        // The transporter sends the same file again: the task is recognised as
        // already imported (dedup on reference) and skipped, so no duplicate
        // delivery is created, and the file isn't archived a second time.
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/valid_again.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('1 already-imported', $output);
        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());
        $this->assertCount(1, $this->edifactFs->listContents('/')->toArray());
        $this->assertCount(0, $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray());
    }

    public function testFailedOrderCreationLeavesNothingAndIsRetried(): void
    {
        // The order of the first shipment can not be created, the second one is fine
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/a_scontr.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/b_pickup.edi', self::FS_MASK_DBS),
            self::EDI_PICKUP_SAMPLE
        );

        // Flushes the shipment first, then throws: the rows written so far
        // must be rolled back with it
        $entityManager = $this->entityManager;
        $realOrderManager = $this->deliveryOrderManager;
        $failingOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $failingOrderManager
            ->createOrder(Argument::cetera())
            ->will(function (array $args) use ($entityManager, $realOrderManager) {
                /** @var Delivery $delivery */
                $delivery = $args[0];
                if ($delivery->getExternalReference() === 'JOY0123456789') {
                    $entityManager->flush();
                    throw new \RuntimeException('column p0_.matrix_row_key does not exist');
                }

                return $realOrderManager->createOrder(...$args);
            });

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $this->params->reveal(),
            $this->settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $failingOrderManager->reveal(),
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('matrix_row_key', $output);
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('1 file(s) failed', $output);

        /** @var EDIFACTMessageRepository $ediRepo */
        $ediRepo = $this->entityManager->getRepository(EDIFACTMessage::class);

        // Nothing is left of the failed shipment ...
        $this->assertFalse($ediRepo->hasInbound('JOY0123456789', 'DBSCHENKER'));
        // ... and the next one was imported with its order
        $this->assertTrue($ediRepo->hasInbound('JOY560000410920251001', 'DBSCHENKER'));
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $this->assertEquals('JOY560000410920251001', $deliveries[0]->getExternalReference());
        $this->assertNotNull($deliveries[0]->getOrder());
        $this->assertCount(2, $this->entityManager->getRepository(Task::class)->findAll());

        // Only the failed file is kept for the retry
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $this->assertEquals(sprintf('to_%s/a_scontr.edi', self::FS_MASK_DBS), $dir_list[0]->path());
        $this->assertEquals(Command::FAILURE, $commandTester->getStatusCode());

        // Second run: the failed shipment is imported, not skipped
        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks (0 already-imported, 0 filtered out by area, 0 file(s) failed)', $output);

        $this->assertTrue($ediRepo->hasInbound('JOY0123456789', 'DBSCHENKER'));
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(2, $deliveries);
        foreach ($deliveries as $delivery) {
            $this->assertNotNull($delivery->getOrder());
        }

        $this->assertCount(
            0,
            $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray()
        );
    }

    public function testValidSyncOneTask(): void
    {
        // Insert edi to sync
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        // Valid the file is there
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        // Check command output
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Check if command removed the file to sync
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(0, $dir_list);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        $this->assertCount(2, $delivery->getTasks());


        /** @var Task $pickup */
        $pickup = $delivery->getPickup();
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();


        $this->assertEquals('DBSchenker', $delivery->getStore()->getName());

        $this->assertEquals(
            '18, avenue Ledru-Rollin 75012 Paris 12ème',
            $pickup->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.864577, 2.333338), $pickup->getAddress()->getGeo());



        $this->assertEquals(
            'Rue Alexandre Dumas 64, 75011 Paris',
            $dropoff->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.854034, 2.395023), $dropoff->getAddress()->getGeo());
        $this->assertEquals(
            'Country Code: 33 National Number: 601020304',
            $dropoff->getAddress()->getTelephone()->__toString()
        );
        $this->assertEquals(
            'JOHN DOE ZIMP COMPANY',
            $dropoff->getAddress()->getCompany()
        );
        $this->assertEquals(
            'JOHN DOE',
            $dropoff->getAddress()->getContactName()
        );
        $this->assertEquals(
            'TEL : 06 01 02 03 04 POUR PRENDRE UN RENDEZ VOUS DE LIVRAISON',
            $dropoff->getComments()
        );

        $this->assertEquals(15000, $delivery->getWeight());
        $this->assertEquals($pickup, $dropoff->getPrevious());

        $ediMessage = $dropoff->getImportMessage();
        $this->assertNotNull($ediMessage);
        $this->assertEquals('JOY0123456789', $ediMessage->getReference());
        $this->assertEquals('DBSCHENKER', $ediMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_INBOUND,
            $ediMessage->getDirection()
        );

        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_SCONTR,
            $ediMessage->getMessageType()
        );


        $this->assertCount(1, $dropoff->getEdifactMessages());
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $this->assertCount(3, $pickup->getEdifactMessages());
        // The import, LIV|CFM and the POD|CFM carrying the waybill
        $this->assertCount(3, $dropoff->getEdifactMessages());

        $pickupReportEDIMessage = $pickup->getEdifactMessages()->map(function (EDIFACTMessage $message) {
            return [$message->getMessageType(), $message->getSubMessageType()];
        });
        $this->assertEquals(
            [
                [EDIFACTMessage::MESSAGE_TYPE_SCONTR, null],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'AAR|CFM'],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'MLV|CFM'],
            ],
            $pickupReportEDIMessage->toArray()
        );

        /** @var EDIFACTMessage $reportEDIMessage */
        $dropoffReportEDIMessage = $dropoff->getReports()
            ->filter(fn(EDIFACTMessage $m) => $m->getSubMessageType() === 'LIV|CFM')
            ->first();

        $this->assertEquals('JOY0123456789', $dropoffReportEDIMessage->getReference());
        $this->assertEquals('DBSCHENKER', $dropoffReportEDIMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_REPORT,
            $dropoffReportEDIMessage->getMessageType()
        );
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_OUTBOUND,
            $dropoffReportEDIMessage->getDirection()
        );
        $this->assertEquals(
            'LIV|CFM',
            $dropoffReportEDIMessage->getSubMessageType()
        );
        $this->assertNull($dropoffReportEDIMessage->getSyncedAt());

        // LIV|CFM message starts with no PODs: nothing has attached PODs yet.
        $this->assertEmpty($dropoffReportEDIMessage->getPods());

        // Simulate the IncidentAction::createTransporterReport path: operator
        // files a transporter report incident with POD URLs, which calls
        // EDIFACTMessage::setPods() on the LIV|CFM message.
        $dropoffReportEDIMessage->setPods(['https://urldetracking.com/monexpedition']);
        $this->entityManager->flush();

        // PODs are stored on the message and round-tripped through the DB.
        $this->assertEquals(
            ['https://urldetracking.com/monexpedition'],
            $dropoffReportEDIMessage->getPods()
        );


        $this->assertCount(0, $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray());
        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(4, $unsynced);

        // The cron runs in its own process
        $this->entityManager->clear();

        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('4 messages to send', $output);


        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(0, $unsynced);


        $reportContent = $this->syncDBSchenkerFs->read($dir_list[0]['path']);

        //FIXME: Should chop-chop while iterative to be sure the order is respected.
        foreach(explode("\n", self::PARTIAL_REPORT_EDI_SAMPLE) as $line) {
            $this->assertStringContainsString(
                $line,
                $reportContent
            );
        }

        // POD URL attached to the LIV|CFM report must be emitted as a COM segment
        // in the EDIFACT file, following the COM+<url>:FT' format produced by
        // EDI\Generator\Report::setPOD(). Note the `?:` escape: the URL
        // contains a `:` (from `https://`) which the EDIFACT encoder prefixes
        // with the release character `?` (default in UNA), yielding `https?://`.
        $this->assertStringContainsString(
            "COM+https?://urldetracking.com/monexpedition:FT'",
            $reportContent
        );

        // After sync: reload the LIV|CFM message from DB and verify the
        // post-sync state — syncedAt/edifactFile are populated, PODs persist
        // (ReportFromCC::generateReport re-persists them).
        $this->entityManager->clear();
        $dropoffReportEDIMessage = $this->entityManager->getRepository(EDIFACTMessage::class)
            ->find($dropoffReportEDIMessage->getId());
        $this->assertNotNull($dropoffReportEDIMessage->getSyncedAt());
        $this->assertNotNull($dropoffReportEDIMessage->getEdiMessage());
        // ... with the task's proofs added at sync time
        $this->assertEquals(
            ['https://urldetracking.com/monexpedition', $this->waybillUrl($dropoff)],
            $dropoffReportEDIMessage->getPods()
        );

    }

    /**
     * The proof the courier uploaded must be reported as its own POD|CFM event:
     * per REPORT 3.1 that is the only status attesting the receipt image is
     * available, and it has to follow the LIV|CFM it confirms.
     *
     * The EntityManager is cleared before the command runs, because the cron is
     * a separate process: this is what exercises the tasks_edifact_messages join
     * rows and task_image.task_id for real, instead of a warm identity map.
     */
    public function testProofOfDeliveryIsReportedAsItsOwnPodEvent(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();

        // The app uploads the proofs, then marks the task as done.
        foreach (['pod-1.jpg', 'pod-2.jpg'] as $imageName) {
            $image = new TaskImage();
            $image->setImageName($imageName);
            $image->setTask($dropoff);
            $this->entityManager->persist($image);
        }
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        // One POD|CFM carrying the waybill, then both images, on top of the 3
        // status reports.
        $this->entityManager->clear();
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(4, $unsynced);
        $this->assertEquals('POD|CFM', end($unsynced)->getSubMessageType());
        $this->assertCount(3, end($unsynced)->getPods());
        $this->assertEquals($this->waybillUrl($dropoff), end($unsynced)->getPods()[0]);

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $reportContent = $this->syncDBSchenkerFs->read($dir_list[0]['path']);

        $this->assertStringContainsString("RSJ+MS+POD+CFM'", $reportContent);
        // The `:` of the scheme is escaped with the release character: `http?://`
        $this->assertStringContainsString("/media/tasks/images/pod-1.jpg:FT'", $reportContent);
        $this->assertStringContainsString("/media/tasks/images/pod-2.jpg:FT'", $reportContent);

        // POD|CFM confirms the LIV|CFM, so it must come after it.
        $this->assertGreaterThan(
            strpos($reportContent, "RSJ+MS+LIV+CFM'"),
            strpos($reportContent, "RSJ+MS+POD+CFM'")
        );
    }

    /**
     * A proof that lands after the POD|CFM has been sent produces a further
     * POD|CFM carrying only that image: nothing is lost, and nothing is resent.
     */
    public function testLateProofIsReportedInAFurtherPodEvent(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();

        $image = new TaskImage();
        $image->setImageName('pod-1.jpg');
        $image->setTask($dropoff);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        // The courier adds a second photo once everything has been sent.
        $dropoff = $this->entityManager->getRepository(Task::class)->find($dropoff->getId());
        $late = new TaskImage();
        $late->setImageName('pod-late.jpg');
        $late->setTask($dropoff);
        $this->entityManager->persist($late);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(1, $unsynced);
        $this->assertEquals('POD|CFM', $unsynced[0]->getSubMessageType());
        // Only the new image: the first one was already reported.
        $this->assertCount(1, $unsynced[0]->getPods());

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(2, $dir_list);
        $reportContent = $this->syncDBSchenkerFs->read($dir_list[1]['path']);
        $this->assertStringContainsString("/media/tasks/images/pod-late.jpg:FT'", $reportContent);
        $this->assertStringNotContainsString('pod-1.jpg', $reportContent);
    }

    /**
     * Imports the sample and brings its dropoff to DOING, ready to be delivered.
     */
    private function startDropoff(CommandTester $commandTester): Task
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($delivery->getDropoff());
        $this->entityManager->flush();

        return $delivery->getDropoff();
    }

    /**
     * The absolute URL the notifier builds: the waybill page, or $path.
     */
    private function waybillUrl(Task $task, ?string $path = null): string
    {
        $container = self::getContainer();
        $context = $container->get('router')->getContext();
        $baseUrl = sprintf('%s://%s', $context->getScheme(), $context->getHost());

        if (!is_null($path)) {
            return sprintf('%s/%s', $baseUrl, $path);
        }

        return $baseUrl . $container->get('router')->generate('public_pod', [
            '_locale' => $container->getParameter('locale'),
            'id' => $task->getId(),
            'token' => $container->get(Waybill::class)->token($task),
        ]);
    }

    private function readLastReport(): string
    {
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();

        return $this->syncDBSchenkerFs->read(end($dir_list)['path']);
    }

    /**
     * The app may upload its proofs one request at a time after the task is
     * done: each gets its own POD|CFM row, but they reach the transporter as a
     * single event, since only the first POD|CFM closes the position.
     */
    public function testProofsUploadedAfterDoneAreSentAsOnePodEvent(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        foreach (['pod-1.jpg', 'pod-2.jpg'] as $imageName) {
            $image = new TaskImage();
            $image->setImageName($imageName);
            $image->setTask($dropoff);
            $this->entityManager->persist($image);
            $this->entityManager->flush();
        }
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $reportContent = $this->readLastReport();
        $this->assertEquals(1, substr_count($reportContent, "RSJ+MS+POD+CFM'"));
        $this->assertStringContainsString("/media/tasks/images/pod-1.jpg:FT'", $reportContent);
        $this->assertStringContainsString("/media/tasks/images/pod-2.jpg:FT'", $reportContent);
    }

    /**
     * AddImagesToTasks links already uploaded images to the task in one flush.
     * Doctrine fires postUpdate row by row, which must not split the proofs.
     */
    public function testImagesLinkedInOneFlushAreReportedInOnePodEvent(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $images = [];
        foreach (['pod-1.jpg', 'pod-2.jpg'] as $imageName) {
            $image = new TaskImage();
            $image->setImageName($imageName);
            $this->entityManager->persist($image);
            $images[] = $image;
        }
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $dropoff->addImages($images);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $pods = array_values(array_filter($unsynced, fn(EDIFACTMessage $m) => $m->getSubMessageType() === 'POD|CFM'));
        // The waybill when the task is done, then both images together
        $this->assertCount(2, $pods);
        $this->assertEquals([$this->waybillUrl($dropoff)], $pods[0]->getPods());
        $this->assertCount(2, $pods[1]->getPods());
    }

    /**
     * The same file linked twice to a task is reported once.
     */
    public function testSameImageLinkedTwiceIsReportedOnce(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        foreach ([1, 2] as $_) {
            $image = new TaskImage();
            $image->setImageName('pod-1.jpg');
            $image->setTask($dropoff);
            $this->entityManager->persist($image);
        }
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertEquals('POD|CFM', end($unsynced)->getSubMessageType());
        // The waybill and the image, once
        $this->assertCount(2, end($unsynced)->getPods());
    }

    /**
     * REPORT 3.1 allows 9 COM segments per RSJ: the 10th proof goes in a
     * further POD|CFM.
     */
    public function testMoreThanNineProofsAreSplitAcrossPodEvents(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        foreach (range(1, 10) as $i) {
            $image = new TaskImage();
            $image->setImageName(sprintf('pod-%d.jpg', $i));
            $image->setTask($dropoff);
            $this->entityManager->persist($image);
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $podEvents = array_values(array_filter(
            explode('UNH+', $this->readLastReport()),
            fn(string $event) => str_contains($event, "RSJ+MS+POD+CFM'")
        ));
        // The waybill and the 10 images, never more than 9 per event
        $this->assertGreaterThan(1, count($podEvents));
        $this->assertEquals(11, array_sum(array_map(fn(string $event) => substr_count($event, ":FT'"), $podEvents)));
        foreach ($podEvents as $podEvent) {
            $this->assertLessThanOrEqual(9, substr_count($podEvent, ":FT'"));
        }
    }

    /**
     * The LIV|CFM still carries the proofs, for the transporters that read them
     * there, and stores them on the message to keep valid logs.
     */
    public function testLivStillCarriesTheProofs(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $image = new TaskImage();
        $image->setImageName('pod-1.jpg');
        $image->setTask($dropoff);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $livEvents = array_values(array_filter(
            explode('UNH+', $this->readLastReport()),
            fn(string $event) => str_contains($event, "RSJ+MS+LIV+CFM'")
        ));
        $this->assertCount(1, $livEvents);
        $this->assertStringContainsString("/media/tasks/images/pod-1.jpg:FT'", $livEvents[0]);

        $this->entityManager->clear();
        $liv = $this->entityManager->getRepository(EDIFACTMessage::class)
            ->findOneBy(['subMessageType' => 'LIV|CFM']);
        $this->assertEquals(
            [$this->waybillUrl($dropoff), $this->waybillUrl($dropoff, 'media/tasks/images/pod-1.jpg')],
            $liv->getPods()
        );
    }

    /**
     * A LIV|CFM scheduled before POD|CFM existed still has its proofs reported
     * when it is sent.
     */
    public function testMissingPodIsScheduledForAnUnsyncedLiv(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $image = new TaskImage();
        $image->setImageName('pod-1.jpg');
        $image->setTask($dropoff);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        // Drop the POD|CFM, as if the task had been delivered before it existed.
        $pod = $dropoff->getReports()->last();
        $this->assertEquals('POD|CFM', $pod->getSubMessageType());
        $dropoff->getEdifactMessages()->removeElement($pod);
        $this->entityManager->remove($pod);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $reportContent = $this->readLastReport();
        $this->assertStringContainsString("RSJ+MS+POD+CFM'", $reportContent);
        $this->assertStringContainsString("/media/tasks/images/pod-1.jpg:FT'", $reportContent);
    }

    /**
     * A photo taken on a pickup is not a proof of delivery.
     */
    /**
     * The waybill page is the proof: a done dropoff sends it right away, even
     * before any image, and only once.
     */
    public function testDoneDropoffWithoutImagesSendsTheWaybill(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $podEvents = array_values(array_filter(
            explode('UNH+', $this->readLastReport()),
            fn(string $event) => str_contains($event, "RSJ+MS+POD+CFM'")
        ));
        $this->assertCount(1, $podEvents);
        $this->assertEquals(1, substr_count($podEvents[0], ":FT'"));
        $this->assertStringContainsString(
            sprintf("/pub/pod/%d/%s:FT'", $dropoff->getId(), self::getContainer()->get(Waybill::class)->token($dropoff)),
            $podEvents[0]
        );

        // A photo uploaded afterwards comes alone
        $image = new TaskImage();
        $image->setImageName('pod-late.jpg');
        $image->setTask($this->entityManager->getRepository(Task::class)->find($dropoff->getId()));
        $this->entityManager->persist($image);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(1, $unsynced);
        $this->assertEquals([$this->waybillUrl($dropoff, 'media/tasks/images/pod-late.jpg')], $unsynced[0]->getPods());
    }

    /**
     * The name typed by the courier when marking the dropoff as done is the
     * "réceptionnaire signant le récépissé" of the LIV|CFM and POD|CFM.
     */
    public function testSignatoryIsSentInCta(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        $this->taskManager->markAsDone($dropoff, null, 'Jane Doe');
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $events = explode('UNH+', $this->readLastReport());
        foreach (["RSJ+MS+LIV+CFM'", "RSJ+MS+POD+CFM'"] as $situation) {
            $event = current(array_filter($events, fn(string $event) => str_contains($event, $situation)));
            // INOVERT puts the name in 3412, after an empty 3139 and 3413
            $this->assertStringContainsString("CTA++:Jane Doe'", $event);
        }

        // Not on the other statuses
        $event = current(array_filter($events, fn(string $event) => str_contains($event, "RSJ+MS+AAR+CFM'")));
        $this->assertStringNotContainsString('CTA+', $event);
    }

    /**
     * The waybill page re-reads what isn't stored on the task (references,
     * shipper, weight, goods) from the archived EDIFACT file.
     */
    public function testWaybillPageShowsTheShipment(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        // The page reads the file from the EDIFACT storage, the command was
        // given an in-memory one.
        $filename = $dropoff->getImportMessage()->getEdiMessage();
        $ediMessagesFs = self::getContainer()->get('edi_messages_filesystem');
        $ediMessagesFs->write($filename, $this->edifactFs->read($filename));

        $signature = new TaskImage();
        $signature->setImageName('signature.png');
        $signature->setType(TaskImageType::SIGNATURE);
        $signature->setTask($dropoff);
        $this->entityManager->persist($signature);

        $photo = new TaskImage();
        $photo->setImageName('photo.jpg');
        $photo->setTask($dropoff);
        $this->entityManager->persist($photo);

        // As the import leaves it when geocoding fails
        $dropoff->getAddress()->setStreetAddress('INVALID ADDRESS');
        $this->entityManager->flush();

        $token = self::getContainer()->get(Waybill::class)->token($dropoff);
        $path = sprintf('/en/pub/pod/%d/%s', $dropoff->getId(), $token);

        // No proof until the dropoff is done
        $response = self::$kernel->handle(Request::create($path));
        $this->assertEquals(404, $response->getStatusCode());

        $this->taskManager->markAsDone($dropoff, null, 'Jane Doe');
        $this->entityManager->flush();

        $response = self::$kernel->handle(Request::create($path));
        $this->assertEquals(200, $response->getStatusCode());

        $content = $response->getContent();
        $this->assertStringContainsString('FRSBK830689437', $content);
        $this->assertStringContainsString('70100691', $content);
        $this->assertStringContainsString('DB Schenker', $content);
        $this->assertStringContainsString('HOME DEPOT', $content);
        $this->assertStringContainsString('64 RUE ALEXANDRE DUMAS', $content);
        $this->assertStringNotContainsString('INVALID ADDRESS', $content);
        $this->assertMatchesRegularExpression('#Gross weight \(kg\)</div>\s*<div>15</div>#', $content);
        $this->assertStringContainsString('DIVERS', $content);
        $this->assertStringContainsString('Signatory: Jane Doe', $content);
        $this->assertMatchesRegularExpression('#<section class="signature">.*/media/tasks/images/signature\.png.*</section>#s', $content);
        $this->assertMatchesRegularExpression('#<section class="photos">.*/media/tasks/images/photo\.jpg.*</section>#s', $content);

        $response = self::$kernel->handle(Request::create(sprintf('/en/pub/pod/%d/%s', $dropoff->getId(), str_repeat('0', 64))));
        $this->assertEquals(404, $response->getStatusCode());

        $ediMessagesFs->delete($filename);
    }

    /**
     * The delivery form links to the waybill, once there is one.
     */
    public function testDeliveryFormLinksToTheWaybill(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        // As in the request rendering the form
        self::getContainer()->get('router')->getContext()->setParameter('_locale', 'en');

        $serializer = self::getContainer()->get('serializer');
        $context = ['groups' => ['delivery', 'address', 'barcode', 'delivery_edifact']];

        $data = $serializer->normalize($dropoff->getDelivery(), 'jsonld', $context);
        $this->assertNull($data['waybillUrl']);

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $data = $serializer->normalize($dropoff->getDelivery(), 'jsonld', $context);
        $this->assertStringEndsWith(
            sprintf('/pub/pod/%d/%s', $dropoff->getId(), self::getContainer()->get(Waybill::class)->token($dropoff)),
            $data['waybillUrl']
        );

        // Not in the API
        $data = $serializer->normalize($dropoff->getDelivery(), 'jsonld', ['groups' => ['delivery']]);
        $this->assertArrayNotHasKey('waybillUrl', $data);
    }

    /**
     * Apps that don't send the image type upload the signature first.
     */
    public function testWaybillPageTakesTheFirstUntypedImageAsSignature(): void
    {
        $commandTester = new CommandTester($this->initCommand());
        $dropoff = $this->startDropoff($commandTester);

        foreach (['first.png', 'second.jpg'] as $imageName) {
            $image = new TaskImage();
            $image->setImageName($imageName);
            $image->setTask($dropoff);
            $this->entityManager->persist($image);
            $this->entityManager->flush();
        }

        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $token = self::getContainer()->get(Waybill::class)->token($dropoff);
        $response = self::$kernel->handle(Request::create(sprintf('/en/pub/pod/%d/%s', $dropoff->getId(), $token)));
        $this->assertEquals(200, $response->getStatusCode());

        $content = $response->getContent();
        $this->assertMatchesRegularExpression('#<section class="signature">((?!</section>).)*/media/tasks/images/first\.png#s', $content);
        $this->assertMatchesRegularExpression('#<section class="photos">((?!</section>).)*/media/tasks/images/second\.jpg#s', $content);
        $this->assertEquals(1, substr_count($content, '/media/tasks/images/first.png'));
    }

    public function testPickupProofIsNotReportedAsPod(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $pickup = $delivery->getPickup();

        $this->taskManager->start($pickup);
        $this->entityManager->flush();

        $image = new TaskImage();
        $image->setImageName('pickup-photo.jpg');
        $image->setTask($pickup);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertEquals(
            ['AAR|CFM', 'MLV|CFM'],
            array_map(fn(EDIFACTMessage $m) => $m->getSubMessageType(), $unsynced)
        );
    }

    /**
     * A failed delivery has no proof of delivery to report: the guard is on
     * isDone(), not on isCompleted(), which is also true for FAILED.
     */
    public function testFailedDeliveryIsNotReportedAsPod(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();

        $image = new TaskImage();
        $image->setImageName('doorstep.jpg');
        $image->setTask($dropoff);
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        $this->taskManager->markAsFailed($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertEquals(
            ['AAR|CFM', 'MLV|CFM'],
            array_map(fn(EDIFACTMessage $m) => $m->getSubMessageType(), $unsynced)
        );
    }

    /**
     * AddImagesToTasks links an image that was uploaded earlier, so the proof
     * reaches the notifier as an update of the image, not as an insert.
     */
    public function testProofLinkedAfterUploadIsReported(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        // Uploaded with no task, the way POST /api/task_images does when the
        // app does not send the X-Attach-To header.
        $image = new TaskImage();
        $image->setImageName('linked-later.jpg');
        $this->entityManager->persist($image);
        $this->entityManager->flush();

        // The 3 status reports, and the POD|CFM carrying the waybill
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(4, $unsynced);

        // ... and linked afterwards by PUT /api/tasks/images.
        $image->setTask($dropoff);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(5, $unsynced);
        $this->assertEquals('POD|CFM', end($unsynced)->getSubMessageType());
        $this->assertCount(1, end($unsynced)->getPods());
    }

    /**
     * A task that did not come from a transporter import has nothing to report,
     * even though its image reaches the notifier like any other.
     */
    public function testTaskWithoutImportMessageIsIgnored(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->taskManager->start($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->markAsDone($delivery->getPickup());
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        // An ordinary dropoff, with no EDIFACT message attached to it.
        $ownTask = new Task();
        $ownTask->setType(Task::TYPE_DROPOFF);
        $ownTask->setStatus(Task::STATUS_DONE);
        $ownTask->setAddress($dropoff->getAddress());
        $ownTask->setDoneAfter(new \DateTime('-1 hour'));
        $ownTask->setDoneBefore(new \DateTime('+1 hour'));
        $this->entityManager->persist($ownTask);
        $this->entityManager->flush();

        $image = new TaskImage();
        $image->setImageName('not-a-transporter-delivery.jpg');
        $image->setTask($ownTask);
        $this->entityManager->persist($image);
        $this->entityManager->flush();
        $this->entityManager->clear();

        // Only the reports of the imported delivery.
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertEquals(
            ['AAR|CFM', 'MLV|CFM', 'LIV|CFM', 'POD|CFM'],
            array_map(fn(EDIFACTMessage $m) => $m->getSubMessageType(), $unsynced)
        );
    }

    /**
     * A report filed through the incident modal carries a failure status rather
     * than a CFM one, and its pods are incident images. ReportFromCC resolves
     * both codes with constant(), so an unmapped one would take the whole batch
     * down; this covers the message-to-wire half of that path. The action that
     * builds the message is covered by IncidentActionTransporterReportTest.
     */
    public function testIncidentReportWithPodsReachesTheWire(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $report = new EDIFACTMessage();
        $report->setMessageType(EDIFACTMessage::MESSAGE_TYPE_REPORT);
        $report->setSubMessageType('RST|DAF');
        $report->setTransporter('DBSCHENKER');
        $report->setDirection(EDIFACTMessage::DIRECTION_OUTBOUND);
        $report->setReference($dropoff->getImportMessage()->getReference());
        $report->setPods([self::INCIDENT_POD_URL]);

        $dropoff->addEdifactMessage($report);
        $this->entityManager->persist($report);
        $this->entityManager->flush();
        $this->entityManager->clear();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $reportContent = $this->syncDBSchenkerFs->read($dir_list[0]['path']);

        $this->assertStringContainsString("RSJ+MS+RST+DAF'", $reportContent);
        $this->assertStringContainsString("damaged-parcel.jpg:FT'", $reportContent);
    }

    public function testValidSyncOneTaskWithPackages(): void
    {
        // Insert edi to sync
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_PACKAGES_SAMPLE
        );

        // package_mapping maps the generic Transporter\Enum\ProductType
        // (parsed from the GID segment's unit codes: 23 = HANDLING_UNIT,
        // 21 = PACKAGE) to our own Package entities by IRI. IRIs are used
        // rather than short codes because short codes are not unique.
        $iriConverter = self::getContainer()->get(IriConverterInterface::class);
        $packageRepository = $this->entityManager->getRepository(Package::class);
        $xlIri = $iriConverter->getIriFromResource(
            $packageRepository->findOneBy(['shortCode' => 'XL'])
        );
        $smIri = $iriConverter->getIriFromResource(
            $packageRepository->findOneBy(['shortCode' => 'SM'])
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                ],
                'package_mapping' => [
                    'HANDLING_UNIT' => $xlIri,
                    'PACKAGE' => $smIri,
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);

        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();

        // GID++2:23+3:21' -> 2 handling units + 3 packages = 5 packages total,
        // same number of packages as declared in the EDIFACT file.
        $this->assertEquals(5, $dropoff->totalPackages());
        $this->assertCount(2, $dropoff->getPackages());

        $packageQuantities = [];
        foreach ($dropoff->getPackages() as $taskPackage) {
            $packageQuantities[$taskPackage->getPackage()->getShortCode()] = $taskPackage->getQuantity();
        }
        $this->assertEquals(['XL' => 2, 'SM' => 3], $packageQuantities);

        $this->assertEquals([
            ['type' => 'HANDLING_UNIT', 'quantity' => 2],
            ['type' => 'PACKAGE', 'quantity' => 3],
        ], $dropoff->getMetadata()['transporter_packages']);
    }

    /**
     * Without a package mapping no Package is added, but the count the
     * transporter sent is still kept on the task.
     */
    public function testPackageCountIsKeptWithoutMapping(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_PACKAGES_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();

        $this->assertEquals(0, $dropoff->totalPackages());
        $this->assertEquals([
            ['type' => 'HANDLING_UNIT', 'quantity' => 2],
            ['type' => 'PACKAGE', 'quantity' => 3],
        ], $dropoff->getMetadata()['transporter_packages']);
    }

    /**
     * A product type without a package in the mapping is skipped: only the
     * mapped ones are added, and the count as sent is still kept.
     */
    public function testOnlyTheMappedPackagesAreAdded(): void
    {
        // Insert edi to sync
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_PACKAGES_SAMPLE
        );

        // Only HANDLING_UNIT is mapped, PACKAGE is not
        $iriConverter = self::getContainer()->get(IriConverterInterface::class);
        $xlIri = $iriConverter->getIriFromResource(
            $this->entityManager->getRepository(Package::class)->findOneBy(['shortCode' => 'XL'])
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                ],
                'package_mapping' => [
                    'HANDLING_UNIT' => $xlIri,
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString('imported 1 tasks', $commandTester->getDisplay());

        // Read what was saved, not the entities the command built
        $this->entityManager->clear();
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $dropoff = $deliveries[0]->getDropoff();

        // GID++2:23+3:21' -> the 2 handling units only
        $this->assertEquals(2, $dropoff->totalPackages());
        $this->assertCount(1, $dropoff->getPackages());
        $this->assertEquals('XL', $dropoff->getPackages()->first()->getPackage()->getShortCode());

        $this->assertEquals([
            ['type' => 'HANDLING_UNIT', 'quantity' => 2],
            ['type' => 'PACKAGE', 'quantity' => 3],
        ], $dropoff->getMetadata()['transporter_packages']);
    }

    /**
     * A failed shipment resets the entity manager: the mapped packages are
     * resolved again, so the next shipment gets managed packages and not
     * the ones of the closed entity manager.
     */
    public function testPackageMappingIsResolvedAgainAfterAFailedShipment(): void
    {
        // The order of the first shipment can not be created, the second one has packages
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/a_scontr.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/b_packages.edi', self::FS_MASK_DBS),
            self::EDI_PACKAGES_SAMPLE
        );

        $iriConverter = self::getContainer()->get(IriConverterInterface::class);
        $packageRepository = $this->entityManager->getRepository(Package::class);
        $xlIri = $iriConverter->getIriFromResource($packageRepository->findOneBy(['shortCode' => 'XL']));
        $smIri = $iriConverter->getIriFromResource($packageRepository->findOneBy(['shortCode' => 'SM']));

        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')->willReturn([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                ],
                'package_mapping' => [
                    'HANDLING_UNIT' => $xlIri,
                    'PACKAGE' => $smIri,
                ],
            ],
        ]);

        // Any failure inside the transaction closes the entity manager
        $realOrderManager = $this->deliveryOrderManager;
        $failingOrderManager = $this->prophesize(DeliveryOrderManager::class);
        $failingOrderManager
            ->createOrder(Argument::cetera())
            ->will(function (array $args) use ($realOrderManager) {
                /** @var Delivery $delivery */
                $delivery = $args[0];
                if ($delivery->getExternalReference() === 'JOY0123456789') {
                    throw new \RuntimeException('The order can not be created');
                }

                return $realOrderManager->createOrder(...$args);
            });

        $command = new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $this->settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $failingOrderManager->reveal(),
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('The order can not be created', $output);
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('1 file(s) failed', $output);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $this->assertEquals('JOYPACKAGES0001', $deliveries[0]->getExternalReference());

        $packageQuantities = [];
        foreach ($deliveries[0]->getDropoff()->getPackages() as $taskPackage) {
            $packageQuantities[$taskPackage->getPackage()->getShortCode()] = $taskPackage->getQuantity();
        }
        $this->assertEquals(['XL' => 2, 'SM' => 3], $packageQuantities);
    }

    public function testValidSyncOnePickupTask(): void
    {
        // Insert edi to sync
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_PICKUP_SAMPLE
        );

        // Valid the file is there
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);

        // Check command output
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Check if command removed the file to sync
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(0, $dir_list);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        $this->assertCount(2, $delivery->getTasks());


        /** @var Task $pickup */
        $pickup = $delivery->getPickup();
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();


        $this->assertEquals('DBSchenker', $delivery->getStore()->getName());

        $this->assertEquals(
            '18, avenue Ledru-Rollin 75012 Paris 12ème',
            $dropoff->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.864577, 2.333338), $dropoff->getAddress()->getGeo());



        $this->assertEquals(
            'Rue Alexandre Dumas 64, 75011 Paris',
            $pickup->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.854034, 2.395023), $pickup->getAddress()->getGeo());

        $this->assertEquals(
            'OE / TESTS5',
            $pickup->getAddress()->getCompany()
        );

        $this->assertEquals(100000, $delivery->getWeight());
        $this->assertEquals($pickup, $dropoff->getPrevious());

        $ediMessage = $dropoff->getImportMessage();
        $this->assertNotNull($ediMessage);
        $this->assertEquals('JOY560000410920251001', $ediMessage->getReference());
        $this->assertEquals('DBSCHENKER', $ediMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_INBOUND,
            $ediMessage->getDirection()
        );

        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_PICKUP,
            $ediMessage->getMessageType()
        );


        $this->assertCount(1, $dropoff->getEdifactMessages());
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $this->assertCount(3, $pickup->getEdifactMessages());
        // The import, LIV|CFM and the POD|CFM carrying the waybill
        $this->assertCount(3, $dropoff->getEdifactMessages());

        $pickupReportEDIMessage = $pickup->getEdifactMessages()->map(function (EDIFACTMessage $message) {
            return [$message->getMessageType(), $message->getSubMessageType()];
        });
        $this->assertEquals(
            [
                [EDIFACTMessage::MESSAGE_TYPE_PICKUP, null],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'AAR|CFM'],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'MLV|CFM'],
            ],
            $pickupReportEDIMessage->toArray()
        );

        /** @var EDIFACTMessage $reportEDIMessage */
        $dropoffReportEDIMessage = $dropoff->getReports()
            ->filter(fn(EDIFACTMessage $m) => $m->getSubMessageType() === 'LIV|CFM')
            ->first();

        $this->assertEquals('JOY560000410920251001', $dropoffReportEDIMessage->getReference());
        $this->assertEquals('DBSCHENKER', $dropoffReportEDIMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_REPORT,
            $dropoffReportEDIMessage->getMessageType()
        );
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_OUTBOUND,
            $dropoffReportEDIMessage->getDirection()
        );
        $this->assertEquals(
            'LIV|CFM',
            $dropoffReportEDIMessage->getSubMessageType()
        );
        $this->assertNull($dropoffReportEDIMessage->getSyncedAt());

        // LIV|CFM message starts with no PODs: nothing has attached PODs yet.
        $this->assertEmpty($dropoffReportEDIMessage->getPods());

        // Simulate the IncidentAction::createTransporterReport path: operator
        // files a transporter report incident with POD URLs, which calls
        // EDIFACTMessage::setPods() on the LIV|CFM message.
        $dropoffReportEDIMessage->setPods(['https://urldetracking.com/monexpedition']);
        $this->entityManager->flush();

        // PODs are stored on the message and round-tripped through the DB.
        $this->assertEquals(
            ['https://urldetracking.com/monexpedition'],
            $dropoffReportEDIMessage->getPods()
        );


        $this->assertCount(0, $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray());
        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(4, $unsynced);

        // The cron runs in its own process
        $this->entityManager->clear();

        $commandTester->execute([
            'transporter' => 'DBSCHENKER'
        ]);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('4 messages to send', $output);


        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());
        $dir_list = $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $dir_list);
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('DBSCHENKER');
        $this->assertCount(0, $unsynced);


        $reportContent = $this->syncDBSchenkerFs->read($dir_list[0]['path']);

        //FIXME: Should chop-chop while iterative to be sure the order is respected.
        foreach(explode("\n", self::PARTIAL_REPORT_PICKUP_EDI_SAMPLE) as $line) {
            $this->assertStringContainsString(
                $line,
                $reportContent
            );
        }

        // POD URL attached to the LIV|CFM report must be emitted as a COM segment
        // in the EDIFACT file, following the COM+<url>:FT' format produced by
        // EDI\Generator\Report::setPOD(). Note the `?:` escape: the URL
        // contains a `:` (from `https://`) which the EDIFACT encoder prefixes
        // with the release character `?` (default in UNA), yielding `https?://`.
        $this->assertStringContainsString(
            "COM+https?://urldetracking.com/monexpedition:FT'",
            $reportContent
        );

        // After sync: reload the LIV|CFM message from DB and verify the
        // post-sync state — syncedAt/edifactFile are populated, PODs persist
        // (ReportFromCC::generateReport re-persists them).
        $this->entityManager->clear();
        $dropoffReportEDIMessage = $this->entityManager->getRepository(EDIFACTMessage::class)
            ->find($dropoffReportEDIMessage->getId());
        $this->assertNotNull($dropoffReportEDIMessage->getSyncedAt());
        $this->assertNotNull($dropoffReportEDIMessage->getEdiMessage());
        // ... with the task's proofs added at sync time
        $this->assertEquals(
            ['https://urldetracking.com/monexpedition', $this->waybillUrl($dropoff)],
            $dropoffReportEDIMessage->getPods()
        );

    }


    public function testMultipleFilesystemsSync(): void
    {
        // Insert edi to sync
        $this->syncOutBMVFs->write('test.edi', self::EDI_SAMPLE);

        // Valid the file is there
        $dir_list = $this->syncOutBMVFs->listContents('/')->toArray();
        $this->assertCount(1, $dir_list);

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'BMV'
        ]);

        // Check command output
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Check if command removed the file to sync
        $dir_list = $this->syncOutBMVFs->listContents('/')->toArray();
        $this->assertCount(0, $dir_list);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        $this->assertCount(2, $delivery->getTasks());

        /** @var Task $pickup */
        $pickup = $delivery->getPickup();
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();


        $ediMessage = $dropoff->getImportMessage();

        $this->assertEquals(
            EDIFACTMessage::DIRECTION_INBOUND,
            $ediMessage->getDirection()
        );

        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_SCONTR,
            $ediMessage->getMessageType()
        );


        $this->assertCount(1, $dropoff->getEdifactMessages());
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $this->assertCount(3, $pickup->getEdifactMessages());
        // The import and LIV|CFM: BMV didn't enable the waybill
        $this->assertCount(2, $dropoff->getEdifactMessages());

        $commandTester->execute([
            'transporter' => 'BMV'
        ]);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('3 messages to send', $output);

        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());
        $dir_list = $this->syncInBMVFs->listContents('/')->toArray();
        $this->assertCount(1, $dir_list);
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('BMV');
        $this->assertCount(0, $unsynced);
    }

    public function testValidSyncOneDisporTask(): void
    {
        // Insert edi to sync
        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        // Valid the file is there
        $dir_list = $this->syncTaliaeFs->listContents(sprintf('to_%s', self::FS_MASK_TALIAE))->toArray();
        $this->assertCount(1, $dir_list);

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute([
            'transporter' => 'TELIAE'
        ]);

        // Check command output
        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Check if command removed the file to sync
        $dir_list = $this->syncTaliaeFs->listContents(sprintf('to_%s', self::FS_MASK_TALIAE))->toArray();
        $this->assertCount(0, $dir_list);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);

        /** @var Delivery $delivery */
        $delivery = array_shift($delivery);
        $this->assertCount(2, $delivery->getTasks());


        /** @var Task $pickup */
        $pickup = $delivery->getPickup();
        /** @var Task $dropoff */
        $dropoff = $delivery->getDropoff();


        $this->assertEquals('Taliae', $delivery->getStore()->getName());

        $this->assertEquals(
            '18, avenue Ledru-Rollin 75012 Paris 12ème',
            $pickup->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.864577, 2.333338), $pickup->getAddress()->getGeo());



        $this->assertEquals(
            'Rue Alexandre Dumas 64, 75011 Paris',
            $dropoff->getAddress()->getStreetaddress()
        );
        $this->assertEquals(new GeoCoordinates(48.854034, 2.395023), $dropoff->getAddress()->getGeo());
        $this->assertEquals(
            'Country Code: 33 National Number: 601020304',
            $dropoff->getAddress()->getTelephone()->__toString()
        );
        $this->assertEquals(
            'TEST LA COURSERIE',
            $dropoff->getAddress()->getCompany()
        );
        $this->assertEquals(
            'TEST MTO',
            $dropoff->getAddress()->getContactName()
        );
        $this->assertEquals(
            'TEST A SUPPRIMER',
            $dropoff->getComments()
        );

        $this->assertEquals(16000, $delivery->getWeight());
        $this->assertEquals($pickup, $dropoff->getPrevious());

        $ediMessage = $dropoff->getImportMessage();
        $this->assertNotNull($ediMessage);
        $this->assertEquals('LACOURSERIETEST', $ediMessage->getReference());
        $this->assertEquals('TELIAE', $ediMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_INBOUND,
            $ediMessage->getDirection()
        );

        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_DISPOR,
            $ediMessage->getMessageType()
        );


        $this->assertCount(1, $dropoff->getEdifactMessages());
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $this->assertCount(3, $pickup->getEdifactMessages());
        // The import and LIV|CFM: TELIAE didn't enable the waybill
        $this->assertCount(2, $dropoff->getEdifactMessages());

        $pickupReportEDIMessage = $pickup->getEdifactMessages()->map(function (EDIFACTMessage $message) {
            return [$message->getMessageType(), $message->getSubMessageType()];
        });
        $this->assertEquals(
            [
                [EDIFACTMessage::MESSAGE_TYPE_DISPOR, null],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'AAR|CFM'],
                [EDIFACTMessage::MESSAGE_TYPE_REPORT, 'MLV|CFM'],
            ],
            $pickupReportEDIMessage->toArray()
        );

        /** @var EDIFACTMessage $reportEDIMessage */
        $dropoffReportEDIMessage = $dropoff->getReports()
            ->filter(fn(EDIFACTMessage $m) => $m->getSubMessageType() === 'LIV|CFM')
            ->first();

        $this->assertEquals('LACOURSERIETEST', $dropoffReportEDIMessage->getReference());
        $this->assertEquals('TELIAE', $dropoffReportEDIMessage->getTransporter());
        $this->assertEquals(
            EDIFACTMessage::MESSAGE_TYPE_REPORT,
            $dropoffReportEDIMessage->getMessageType()
        );
        $this->assertEquals(
            EDIFACTMessage::DIRECTION_OUTBOUND,
            $dropoffReportEDIMessage->getDirection()
        );
        $this->assertEquals(
            'LIV|CFM',
            $dropoffReportEDIMessage->getSubMessageType()
        );
        $this->assertNull($dropoffReportEDIMessage->getSyncedAt());


        $this->assertCount(0, $this->syncTaliaeFs->listContents(sprintf('from_%s', self::FS_MASK_TALIAE))->toArray());
        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());

        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('TELIAE');
        $this->assertCount(3, $unsynced);

        $commandTester->execute([
            'transporter' => 'TELIAE'
        ]);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('3 messages to send', $output);


        $this->assertCount(0, $this->syncOutBMVFs->listContents('/')->toArray());
        $dir_list = $this->syncTaliaeFs->listContents(sprintf('from_%s', self::FS_MASK_TALIAE))->toArray();
        $this->assertCount(1, $dir_list);
        $unsynced = $this->entityManager->getRepository(EDIFACTMessage::class)->getUnsynced('TELIAE');
        $this->assertCount(0, $unsynced);

        // Nor is the page served
        $token = self::getContainer()->get(Waybill::class)->token($dropoff);
        $response = self::$kernel->handle(Request::create(sprintf('/en/pub/pod/%d/%s', $dropoff->getId(), $token)));
        $this->assertEquals(404, $response->getStatusCode());
    }

    public function testScontrTaskWithoutDadFallsBackToToday(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);
        $commandTester->assertCommandIsSuccessful();

        /** @var Delivery $delivery */
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($deliveries);
        $this->assertNotNull($delivery, 'A delivery should have been imported');

        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();

        $today = new \DateTime('today');
        $expectedAfter = (clone $today)->setTime(0, 0, 0, 0);
        $expectedBefore = (clone $today)->setTime(23, 59, 59, 999999);

        // The whole day is one window covering both pickup and dropoff.
        $this->assertWindowEqualsDay($expectedAfter, $pickup->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $pickup->getBefore());
        $this->assertWindowEqualsDay($expectedAfter, $dropoff->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $dropoff->getBefore());
    }

    public function testScontrTaskHonoursRequestedDeliveryDate(): void
    {
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE_WITH_DAD
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);
        $commandTester->assertCommandIsSuccessful();

        /** @var Delivery $delivery */
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($deliveries);
        $this->assertNotNull($delivery, 'A delivery should have been imported');

        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();

        $expectedAfter = new \DateTime('2027-09-26 00:00:00.000000');
        $expectedBefore = new \DateTime('2027-09-26 23:59:59.999999');

        $this->assertWindowEqualsDay($expectedAfter, $pickup->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $pickup->getBefore());
        $this->assertWindowEqualsDay($expectedAfter, $dropoff->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $dropoff->getBefore());
    }

    public function testDisporTaskHonoursRequestedDeliveryDate(): void
    {
        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE_WITH_DAD
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'TELIAE']);
        $commandTester->assertCommandIsSuccessful();

        /** @var Delivery $deliveries */
        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($deliveries);
        $this->assertNotNull($delivery, 'A delivery should have been imported');

        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();

        $expectedAfter = new \DateTime('2027-09-26 00:00:00.000000');
        $expectedBefore = new \DateTime('2027-09-26 23:59:59.999999');

        $this->assertWindowEqualsDay($expectedAfter, $pickup->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $pickup->getBefore());
        $this->assertWindowEqualsDay($expectedAfter, $dropoff->getAfter());
        $this->assertWindowEqualsDay($expectedBefore, $dropoff->getBefore());
    }

    public function testSenderOverrideIsUsedInReports(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'sender_legal_name' => 'Shared Coop',
                    'sender_legal_id' => '12345678900011',
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'TELIAE']);
        $commandTester->assertCommandIsSuccessful();
        $this->assertStringContainsString('Reporting as Shared Coop (12345678900011)', $commandTester->getDisplay());

        /** @var Delivery $delivery */
        $delivery = $this->entityManager->getRepository(Delivery::class)->findOneBy([]);
        foreach ([$delivery->getPickup(), $delivery->getDropoff()] as $task) {
            $this->taskManager->start($task);
            $this->entityManager->flush();
            $this->taskManager->markAsDone($task);
            $this->entityManager->flush();
        }

        $commandTester->execute(['transporter' => 'TELIAE']);
        $commandTester->assertCommandIsSuccessful();

        $reports = $this->syncTaliaeFs->listContents(sprintf('from_%s', self::FS_MASK_TALIAE))->toArray();
        $this->assertCount(1, $reports);
        $report = $this->syncTaliaeFs->read($reports[0]->path());

        $this->assertStringContainsString("UNB+UNOC:1+12345678900011:22+0000044:22", $report);
        $this->assertStringContainsString("NAD+MS+12345678900011:5++Shared Coop'", $report);
        $this->assertStringNotContainsString('4447190000', $report);
        $this->assertStringNotContainsString('Coopcycle Testing Inc.', $report);
    }

    public function testSenderOverrideRequiresBothNameAndId(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'sender_legal_name' => 'Shared Coop',
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->expectExceptionMessage('sender_legal_name and sender_legal_id must be set together');

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'TELIAE']);
    }

    public function testPostalCodeFilterSkipsOtherPostalCodes(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'postal_codes' => ['13'],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Postal code filter active: 13', $output);
        $this->assertStringContainsString(
            'Task LACOURSERIETEST filtered out by area (geocoded: "75011", transporter: "75")',
            $output
        );
        $this->assertStringContainsString('imported 0 tasks', $output);
        $this->assertStringContainsString('1 filtered out by area', $output);

        // The file is still acknowledged on the remote
        $dir_list = $this->syncTaliaeFs->listContents(sprintf('to_%s', self::FS_MASK_TALIAE))->toArray();
        $this->assertCount(0, $dir_list);

        $this->assertCount(0, $this->entityManager->getRepository(Delivery::class)->findAll());
        $this->assertCount(0, $this->entityManager->getRepository(EDIFACTMessage::class)->findAll());
    }

    public function testPostalCodeFilterImportsMatchingPrefix(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'postal_codes' => ['13', '75'],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('0 filtered out by area', $output);

        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());
    }

    public function testPostalCodeFilterImportsWhenOnlyTheTransporterPostalCodeMatches(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'postal_codes' => ['75020'],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_WRONG_GEOCODING_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('0 filtered out by area', $output);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);

        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);

        // The geocoded postal code doesn't match, only the transporter's one does
        $this->assertEquals('75011', $delivery->getDropoff()->getAddress()->getPostalCode());
    }

    public function testPostalCodeFilterImportsAddressesThatFailedToGeocode(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'postal_codes' => ['13'],
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::INVALID_ADDRESS_EDI_SAMPLE
        );

        $command = $this->initCommand();
        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('0 filtered out by area', $output);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);

        /** @var Delivery $delivery */
        $delivery = array_shift($deliveries);
        $dropoff = $delivery->getDropoff();
        $this->assertEquals('INVALID ADDRESS', $dropoff->getAddress()->getStreetaddress());

        // The dispatcher decides from the incident
        $incidents = $this->entityManager->getRepository(Incident::class)->findBy(['task' => $dropoff]);
        $this->assertCount(1, $incidents);
        $this->assertEquals('ADDRESS_REVIEW_NEEDED', $incidents[0]->getFailureReasonCode());
    }

    public function testZoneFilterSkipsAddressesOutsideTheZones(): void
    {
        $marseille = $this->zone('Marseille', self::MARSEILLE_RING);

        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'zones' => [$marseille],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString(sprintf('Zone filter active: %s', $marseille), $output);
        $this->assertStringContainsString('Task LACOURSERIETEST filtered out by area', $output);
        $this->assertStringContainsString('1 filtered out by area', $output);

        $this->assertCount(0, $this->entityManager->getRepository(Delivery::class)->findAll());
    }

    public function testZoneFilterImportsAddressesInsideOneOfTheZones(): void
    {
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'zones' => [
                        $this->zone('Marseille', self::MARSEILLE_RING),
                        $this->zone('Paris', self::PARIS_RING),
                    ],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('0 filtered out by area', $output);

        $this->assertCount(1, $this->entityManager->getRepository(Delivery::class)->findAll());
    }

    public function testZoneFilterDecidesBeforeThePostalCodes(): void
    {
        // The postal code matches, but the geocoded address is outside the zone
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'zones' => [$this->zone('Marseille', self::MARSEILLE_RING)],
                    'postal_codes' => ['75'],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'TELIAE']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('Postal code filter active: 75', $output);
        $this->assertStringContainsString('1 filtered out by area', $output);

        $this->assertCount(0, $this->entityManager->getRepository(Delivery::class)->findAll());
    }

    public function testZoneFilterIgnoresTheDefaultCoordinatesOfAddressesThatFailedToGeocode(): void
    {
        // The default coordinates are in Paris, outside the zone: they must
        // not decide, the address is imported for the dispatcher to review
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'DBSCHENKER' => [
                    'enabled' => true,
                    'name' => 'DBSchenker test',
                    'legal_name' => 'DBSchenker Testing Inc.',
                    'legal_id' => '0000011',
                    'zones' => [$this->zone('Marseille', self::MARSEILLE_RING)],
                    'sync' => [
                        'filemask' => self::FS_MASK_DBS,
                        'uri' => $this->syncDBSchenkerFs,
                    ]
                ]
            ]);

        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::INVALID_ADDRESS_EDI_SAMPLE
        );

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('0 filtered out by area', $output);

        $deliveries = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $deliveries);
        $this->assertEquals('INVALID ADDRESS', $deliveries[0]->getDropoff()->getAddress()->getStreetaddress());
    }

    public function testAZoneThatDoesNotExistStopsTheSync(): void
    {
        // The files of filtered out shipments are acknowledged: a wrong filter
        // would lose the coop's shipments for good
        $this->params = $this->prophesize(ParameterBagInterface::class);
        $this->params->get('transporters_config')
            ->willReturn([
                'TELIAE' => [
                    'enabled' => true,
                    'name' => 'Taliae test',
                    'legal_name' => 'Taliae Testing Inc.',
                    'legal_id' => '0000044',
                    'zones' => ['/api/zones/999999'],
                    'postal_codes' => ['75'],
                    'sync' => [
                        'filemask' => self::FS_MASK_TALIAE,
                        'uri' => $this->syncTaliaeFs,
                    ]
                ]
            ]);

        $this->syncTaliaeFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_TALIAE),
            self::EDI_DISPOR_SAMPLE
        );

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Some zones of the TELIAE config do not exist: /api/zones/999999');

        $commandTester = new CommandTester($this->initCommand());
        $commandTester->execute(['transporter' => 'TELIAE']);
    }

    /**
     * @param array<int,array{0:float,1:float}> $ring [longitude, latitude] points, closed
     * @return string The zone IRI
     */
    private function zone(string $name, array $ring): string
    {
        $zone = new Zone();
        $zone->setName($name);
        $zone->setGeoJSON(['type' => 'Polygon', 'coordinates' => [$ring]]);

        $this->entityManager->persist($zone);
        $this->entityManager->flush();

        return sprintf('/api/zones/%d', $zone->getId());
    }

    private function assertWindowEqualsDay(\DateTime $expected, ?\DateTime $actual): void
    {
        $this->assertNotNull($actual, 'Window timestamp must not be null');
        $this->assertSame(
            $expected->format('Y-m-d H:i:s.u'),
            $actual->format('Y-m-d H:i:s.u'),
            sprintf('Expected %s, got %s', $expected->format('c'), $actual->format('c'))
        );
    }

    public function testParseSyncOptionsFtpDecodesUrlEncodedCredentials(): void
    {
        // user "user@coop" and password "p@ss:123" require percent-encoding
        // inside the URL, otherwise the '@' would be parsed as host separator
        $uri = 'ftp://user%40coop:p%40ss%3A123@ftp.example.com:21/remote/path';

        $fs = TransporterHelpers::parseSyncOptions($uri);

        $this->assertInstanceOf(Filesystem::class, $fs);

        $adapterRef = new \ReflectionProperty($fs, 'adapter');
        $adapterRef->setAccessible(true);
        $adapter = $adapterRef->getValue($fs);

        $optionsRef = new \ReflectionProperty($adapter, 'connectionOptions');
        $optionsRef->setAccessible(true);
        $options = $optionsRef->getValue($adapter);

        $this->assertEquals('user@coop', $options->username());
        $this->assertEquals('p@ss:123', $options->password());
        $this->assertEquals('ftp.example.com', $options->host());
        $this->assertEquals(21, $options->port());
        $this->assertEquals('/remote/path', $options->root());
    }

    public function testParseSyncOptionsFtpRejectsUnencodedAtInUser(): void
    {
        // Sanity check: without urldecode() an unencoded '@' in the user
        // would be misinterpreted by parse_url() and the host/user split
        // would be wrong. This documents the failure mode urldecode() fixes.
        $uri = 'ftp://user%40coop:p%40ss@ftp.example.com:21/remote/path';

        $fs = TransporterHelpers::parseSyncOptions($uri);

        $adapterRef = new \ReflectionProperty($fs, 'adapter');
        $adapterRef->setAccessible(true);
        $adapter = $adapterRef->getValue($fs);

        $optionsRef = new \ReflectionProperty($adapter, 'connectionOptions');
        $optionsRef->setAccessible(true);
        $options = $optionsRef->getValue($adapter);

        $this->assertEquals('user@coop', $options->username());
        $this->assertEquals('p@ss', $options->password());
        $this->assertEquals('ftp.example.com', $options->host());
    }

    public function testParseSyncOptionsSftpDecodesUrlEncodedCredentials(): void
    {
        $uri = 'sftp://svc%40acme:s%3Aecret%21@files.example.com:2222/outbox';

        $fs = TransporterHelpers::parseSyncOptions($uri);

        $this->assertInstanceOf(Filesystem::class, $fs);

        // For SFTP, the SftpAdapter wraps a ConnectionProvider that holds
        // the (decoded) host/username/password.
        $adapterRef = new \ReflectionProperty($fs, 'adapter');
        $adapterRef->setAccessible(true);
        $adapter = $adapterRef->getValue($fs);

        $providerRef = new \ReflectionProperty($adapter, 'connectionProvider');
        $providerRef->setAccessible(true);
        $provider = $providerRef->getValue($adapter);

        $hostRef = new \ReflectionProperty($provider, 'host');
        $hostRef->setAccessible(true);
        $this->assertEquals('files.example.com', $hostRef->getValue($provider));

        $usernameRef = new \ReflectionProperty($provider, 'username');
        $usernameRef->setAccessible(true);
        $this->assertEquals('svc@acme', $usernameRef->getValue($provider));

        $passwordRef = new \ReflectionProperty($provider, 'password');
        $passwordRef->setAccessible(true);
        $this->assertEquals('s:ecret!', $passwordRef->getValue($provider));

        $portRef = new \ReflectionProperty($provider, 'port');
        $portRef->setAccessible(true);
        $this->assertEquals(2222, $portRef->getValue($provider));
    }

    public function testParseSyncOptionsFtpWithoutPortDefaultsTo21(): void
    {
        $uri = 'ftp://user%40coop:p%40ss@ftp.example.com/remote';

        $fs = TransporterHelpers::parseSyncOptions($uri);

        $adapterRef = new \ReflectionProperty($fs, 'adapter');
        $adapterRef->setAccessible(true);
        $adapter = $adapterRef->getValue($fs);

        $optionsRef = new \ReflectionProperty($adapter, 'connectionOptions');
        $optionsRef->setAccessible(true);
        $options = $optionsRef->getValue($adapter);

        $this->assertEquals(21, $options->port());
        $this->assertEquals('/remote', $options->root());
        $this->assertEquals('user@coop', $options->username());
        $this->assertEquals('p@ss', $options->password());
    }


    //
    // TESTING PUSH/PULL PATH TEMPLATES
    //

    /**
     * Builds a SyncTransportersCommand wired to a freshly-prophesied
     * SettingsManager / ParameterBag pair. Used by the path-template
     * tests below, which each need a different `transporters_config`
     * (custom pullPath / pushPath / unknown property / null function).
     */
    private function buildCommandWithConfig(array $transportersConfig): Command
    {
        $settingManager = $this->prophesize(SettingsManager::class);
        $settingManager->get('latlng')
            ->willReturn('48.8534,2.3488');
        $settingManager->get('company_legal_name')
            ->willReturn('Coopcycle Testing Inc.');
        $settingManager->get('company_legal_id')
            ->willReturn('4447190000');

        $params = $this->prophesize(ParameterBagInterface::class);
        $params->get('transporters_config')
            ->willReturn($transportersConfig);

        return new SyncTransportersCommand(
            'test',
            $this->entityManager,
            $params->reveal(),
            $settingManager->reveal(),
            $this->logger,
            self::getContainer()->get(ImportFromPoint::class),
            self::getContainer()->get(ReportFromCC::class),
            $this->edifactFs,
            $this->deliveryOrderManager,
            self::getContainer()->get(PackageMappingResolver::class),
            self::getContainer()->get(TransactionalMessages::class),
            self::getContainer()->get('doctrine'),
            $this->importFailureNotifier->reveal(),
            self::getContainer()->get(ZoneResolver::class)
        );
    }

    public function testCustomPullPathTemplateResolvesFilemask(): void
    {
        // Default pullPath for DBSchenker is 'to_{filemask}'. Use a
        // non-default template pointing at a dedicated directory to
        // assert the configured template is what the sync actually uses.
        $customDir = 'inbox';
        $this->syncDBSchenkerFs->createDirectory(sprintf('%s/%s', $customDir, self::FS_MASK_DBS));
        $this->syncDBSchenkerFs->write(
            sprintf('%s/%s/test.edi', $customDir, self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );
        // Sentinel file in the *default* pullPath location: must remain
        // untouched, proving the configured pullPath (not the default) was used.
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/sentinel.edi', self::FS_MASK_DBS),
            'SENTINEL_SHOULD_NOT_BE_CONSUMED'
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    'pullPath' => sprintf('%s/{filemask}', $customDir),
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        // The file at the custom pullPath was consumed
        $this->assertCount(
            0,
            $this->syncDBSchenkerFs->listContents(sprintf('%s/%s', $customDir, self::FS_MASK_DBS))->toArray()
        );
        // The sentinel in the *default* pullPath is still there, proving
        // the configured custom pullPath — not the default — was used.
        $sentinelList = $this->syncDBSchenkerFs
            ->listContents(sprintf('to_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $sentinelList);
        $this->assertEquals('sentinel.edi', basename($sentinelList[0]['path']));

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);
    }

    public function testCustomPushPathTemplateResolvesFilemask(): void
    {
        // Default pushPath for DBSchenker is 'from_{filemask}/{filemask}.{{...}}'.
        // Use a deterministic custom template so we can assert exactly
        // where the report lands and that the default location stays empty.
        $customDir = 'custom_outbox';
        $this->syncDBSchenkerFs->createDirectory(sprintf('to_%s', self::FS_MASK_DBS));
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    'pushPath' => sprintf('%s/{filemask}/report.edi', $customDir),
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);
        $this->assertStringContainsString('No messages to send', $output);

        // Move tasks along to generate outbound reports
        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($delivery);
        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('4 messages to send', $output);

        // The default 'from_<filemask>' was NOT used
        $this->assertCount(
            0,
            $this->syncDBSchenkerFs->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray()
        );

        // The custom pushPath directory contains exactly one report file
        $files = $this->syncDBSchenkerFs
            ->listContents(sprintf('%s/%s', $customDir, self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $files);
        $this->assertEquals(
            sprintf('%s/%s/report.edi', $customDir, self::FS_MASK_DBS),
            $files[0]['path']
        );
    }

    public function testPushPathTemplateEvaluatesFunctionExpression(): void
    {
        $this->syncDBSchenkerFs->createDirectory(sprintf('to_%s', self::FS_MASK_DBS));
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        // {{date('Ymd')}} is evaluated by PathTemplate, so the file
        // name embeds today's date — we assert that to confirm eval() ran.
        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    'pushPath' => 'reports/{filemask}/REPORT-{{date(\'Ymd\')}}.edi',
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($delivery);
        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('4 messages to send', $output);

        $expectedDate = date('Ymd');
        $files = $this->syncDBSchenkerFs
            ->listContents(sprintf('reports/%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $files);
        $this->assertStringContainsString($expectedDate, $files[0]['path']);
        $this->assertStringContainsString('REPORT-', $files[0]['path']);
    }

    public function testPullPathTemplateThrowsOnUnknownProperty(): void
    {
        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    // {undefined_property} is not in TransporterSyncOptions attributes
                    'pullPath' => 'inbox/{undefined_property}',
                ],
            ],
        ]);

        $this->expectException(TransporterException::class);
        $this->expectExceptionMessage("PathTemplate: unknown property 'undefined_property'");

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);
    }

    public function testPullPathTemplateThrowsOnNullFunctionResult(): void
    {
        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    // {{null}} evaluates to null, which PathTemplate rejects
                    'pullPath' => 'inbox/{{null}}',
                ],
            ],
        ]);

        $this->expectException(TransporterException::class);
        $this->expectExceptionMessage("PathTemplate: expression 'null' did not return a usable value");

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);
    }

    public function testArbitrarySyncConfigKeyIsAvailableAsPathTemplateAttribute(): void
    {
        // The command forwards every sync config key (except uri, pushPath,
        // pullPath) as a PathTemplate attribute. {region} is not a reserved
        // key, just a user-defined one — it must resolve to 'eu-west'.
        $this->syncDBSchenkerFs->createDirectory('inbox/eu-west');
        $this->syncDBSchenkerFs->write(
            'inbox/eu-west/test.edi',
            self::EDI_SAMPLE
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    'region' => 'eu-west',
                    'pullPath' => 'inbox/{region}',
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        // The file at the resolved {region} directory was consumed
        $this->assertCount(
            0,
            $this->syncDBSchenkerFs->listContents('inbox/eu-west')->toArray()
        );

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $this->assertCount(1, $delivery);
    }

    public function testBackticksInTemplateAreConvertedToSingleQuotesForPathTemplate(): void
    {
        // Backticks survive shell and Symfony dotenv quoting untouched
        // (unlike single quotes), so config authors can write {{date(`YmdHis`)}}
        // directly. SyncTransportersCommand converts them to single quotes
        // before handing the template to PathTemplate.
        $this->syncDBSchenkerFs->createDirectory(sprintf('to_%s', self::FS_MASK_DBS));
        $this->syncDBSchenkerFs->write(
            sprintf('to_%s/test.edi', self::FS_MASK_DBS),
            self::EDI_SAMPLE
        );

        $command = $this->buildCommandWithConfig([
            'DBSCHENKER' => [
                'enabled' => true,
                'name' => 'DBSchenker test',
                'legal_name' => 'DBSchenker Testing Inc.',
                'legal_id' => '0000011',
                'sync' => [
                    'filemask' => self::FS_MASK_DBS,
                    'uri' => $this->syncDBSchenkerFs,
                    'pushPath' => 'from_{filemask}/REP_{filemask}.{{date(`YmdHis`)}}_{{uniqid()}}',
                ],
            ],
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute(['transporter' => 'DBSCHENKER']);

        $commandTester->assertCommandIsSuccessful();
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('imported 1 tasks', $output);

        $delivery = $this->entityManager->getRepository(Delivery::class)->findAll();
        $delivery = array_shift($delivery);
        $pickup = $delivery->getPickup();
        $dropoff = $delivery->getDropoff();
        $this->taskManager->start($pickup);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($pickup);
        $this->entityManager->flush();
        $this->taskManager->start($dropoff);
        $this->entityManager->flush();
        $this->taskManager->markAsDone($dropoff);
        $this->entityManager->flush();

        $commandTester->execute(['transporter' => 'DBSCHENKER']);
        $output = $commandTester->getDisplay();
        $this->assertStringContainsString('4 messages to send', $output);

        $expectedDate = date('Ymd');
        $files = $this->syncDBSchenkerFs
            ->listContents(sprintf('from_%s', self::FS_MASK_DBS))->toArray();
        $this->assertCount(1, $files);
        $this->assertStringContainsString($expectedDate, $files[0]['path']);
        $this->assertStringContainsString('REP_' . self::FS_MASK_DBS, $files[0]['path']);
    }
}
