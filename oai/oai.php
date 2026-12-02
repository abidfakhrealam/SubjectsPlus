<?php
/**
 * Created by PhpStorm.
 * User: jlittle
 * Date: 7/14/16
 * Time: 11:25 AM
 */

// errors are no longer forced on screen here: they printed server paths to anyone (SPA-04);
// the site-wide error policy in config.php applies.


use SubjectsPlus\Control\BaseUrl;
use SubjectsPlus\Control\OAI\Repo;
use SubjectsPlus\Control\OAI\Request;

header("Content-type: text/xml");


include_once ('../control/includes/autoloader.php');
include_once('../control/includes/config.php');

if(isset($language)) {
    $lang = $language;
} else {
    $lang = "English";
}


$baseUrl = function($BaseUrl) {
    // Function to add http prefix if missing
    if (substr($BaseUrl,0,4) == 4) {
       return $BaseUrl;
    } else {
       return "http:" . $BaseUrl;
    }
};


$setup = array('repositoryName'   => $resource_name,
                'baseUrl'         => $baseUrl($BaseURL) . 'oai/oai.php',
                'adminEmail'      => $administrator_email,
                'publisher'       => $institution_name,
                'identifierUrl'   =>  $baseUrl($BaseURL) . 'subjects/guide.php?id=',
                'language'        => $lang);

$repo = new Repo(new XSLTProcessor(),$setup);

$verb = isset($_GET['verb']) && is_string($_GET['verb']) ? $_GET['verb'] : '';

if ($verb === 'Identify') {
    $request = new Request('Identify',$_SERVER['QUERY_STRING']);
    echo $repo->processRequest($request);
}

if ($verb === '') {
    $request = new Request('badVerb',$_SERVER['QUERY_STRING']);
    echo $repo->processRequest($request);
}

if ($verb === 'ListSets') {
    $request = new Request('ListSets', $_SERVER['QUERY_STRING']);
    echo $repo->processRequest($request);
}

if ($verb === 'ListMetadataFormats') {
    $request = new Request('ListMetadataFormats',$_SERVER['QUERY_STRING']);
    echo $repo->processRequest($request);

}

if ($verb === 'GetRecord') {
    $request = new Request('GetRecord',$_SERVER['QUERY_STRING']);
    $request->identifier = (int) ($_GET['Identifier'] ?? ($_GET['identifier'] ?? 0));
    echo $repo->getRecord($request);
}

if ($verb === 'ListRecords') {
    $request = new Request('ListRecords',$_SERVER['QUERY_STRING']);
    echo $repo->listRecords();
}

if ($verb === 'records') {
    echo $repo->allRecordsXml();

}