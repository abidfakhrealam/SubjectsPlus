<?php
namespace SubjectsPlus\Control\OAI;

use DOMDocument;
use SubjectsPlus\Control\BaseUrl;
use SubjectsPlus\Control\Querier;
use XSLTProcessor;

/**
 * Created by PhpStorm.
 * User: jlittle
 * Date: 7/14/16
 * Time: 12:12 PM
 */
#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Repo
{
    private $repositoryName;
    private $baseUrl;
    private $adminEmail;
    private $publisher;
    private $language;
    private $identifierUrl;
    private $xslt;


    public function __construct(XSLTProcessor $xslt, array $setup)
    {
        $this->xslt = $xslt;
        $this->repositoryName = $setup['repositoryName'];
        $this->baseUrl = $setup['baseUrl'];
        $this->adminEmail = $setup['adminEmail'];
        $this->publisher = $setup['publisher'];
        $this->language = $setup['language'];
        $this->identifierUrl = $setup['identifierUrl'];
    }

    public function processRequest(Request $request)
    {
        $xsl = new DOMDocument();
        $xsl->load('./xsl/' . $request->verb . '.xsl');
        $this->xslt->importStylesheet($xsl);
        $this->setupBasicParams($this->xslt);
        return $this->xslt->transformToXml($xsl);
    }

    public function getRecords() {
        $recordList = new RecordList(new Querier());
        $xml = new DOMDocument();
        $xml->loadXML('<ListRecords xmlns="http://www.openarchives.org/OAI/2.0/"></ListRecords>');

        foreach ($recordList->getRecords() as $record) {
            $xsl = new DOMDocument();
            $xsl->load('./xsl/singleRecord.xsl');
            $this->xslt->importStylesheet($xsl);

            $this->setupBasicParams($this->xslt);
            $this->setupDcParams($this->xslt, $record);

            $f = $xml->createDocumentFragment();
            $f->appendXML($this->xslt->transformToXml($xsl));
            $xml->documentElement->appendChild($f);

        }

        $xml->saveXML();
        $xml->save('../assets/cache/recordlist.xml');

        return $xml;
    }

    public function getRecord(Request $request)
    {
        $record = new Record(new Querier());
        if (!$record->getRecord((int) $request->identifier)) {
            return $this->processRequest(new Request('badArgument', ''));
        }
        $xsl = new DOMDocument();
        $xsl->load('./xsl/GetRecord.xsl');
        $this->xslt->importStylesheet($xsl);

        $this->setupBasicParams($this->xslt);
        $this->setupDcParams($this->xslt, $record);
        return $this->xslt->transformToXml($xsl);
    }

    /** Path of the cached record list (also read by xsl/ListRecords.xsl). */
    private function recordListPath() {
        return '../assets/cache/recordlist.xml';
    }

    /**
     * Rebuild the record list at most every 15 minutes. It was rebuilt (one query and one XSLT run per
     * guide, then a file write) on every anonymous ListRecords request (SPA-07).
     */
    private function freshRecordList() {
        $path = $this->recordListPath();
        if (is_file($path) && filemtime($path) > time() - 900) {
            return false;
        }
        $this->getRecords();
        return true;
    }

    public function allRecordsXml() {
      $this->freshRecordList();
      $cached = @file_get_contents($this->recordListPath());
      return $cached !== false ? $cached : $this->getRecords()->saveXML();
    }

    public function listRecords()
    {
        //write the xml file first (when it is missing or older than 15 minutes)
        $this->freshRecordList();

        $xsl = new DOMDocument();
        $xsl->load('./xsl/ListRecords.xsl');
        $this->xslt->importStylesheet($xsl);

        $this->setupBasicParams($this->xslt);
        return $this->xslt->transformToXml($xsl);
    }


    public function setupBasicParams(XSLTProcessor $xslt)
    {
        global $baseUrl;
        
        $xslt->setParameter('', 'responseDate', date('c'));
        $xslt->setParameter('', 'recordDate', date('Y-m-d'));
        $xslt->setParameter('', 'repositoryName', (string) $this->repositoryName);
        $xslt->setParameter('', 'baseUrl', (string) $this->baseUrl);
        $xslt->setParameter('', 'adminEmail', (string) $this->adminEmail);
    }

    public function setupDcParams(XSLTProcessor $xslt, Record $record)
    {
        // every value as a string: a guide without a description (or owner, or date) passed null, and
        // XSLTProcessor::setParameter() throws a ValueError for null, so ListRecords crashed (4.8.1)
        $params = array(
            'creator'     => $record->getCreator(),
            'title'       => $record->getTitle(),
            'description' => $record->getDescription(),
            'date'        => $record->getDate(),
            'format'      => $record->getFormat(),
            'language'    => $record->getLanguage(),
            'publisher'   => $record->getPublisher(),
            'identifier'  => $record->getIdentifier(),
            'url'         => $this->identifierUrl . $record->getIdentifier(),
            'type'        => $record->getType(),
        );
        foreach ($params as $name => $value) {
            $xslt->setParameter('', $name, (string) $value);
        }
    }
}
