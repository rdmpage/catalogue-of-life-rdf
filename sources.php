<?php

// Parse source information for datasets and output as triples

// Source is modelled as a dataset

// The CoL YAML can have some *cough* interetsing properties

/*

e.g. 100954.yaml

creator:
  - family: Don E. Wilson
  - family: Russell A. Mittermeier
  - given: Jr
    family: Thomas E. Lacher

*/

error_reporting(E_ALL);

require_once(__DIR__ . '/shared.php');
require_once(__DIR__ . '/vendor/autoload.php');

use Symfony\Component\Yaml\Yaml;

$debug = false;
//$debug = true;

// CoL
$basedir = '2026-05-15_xr_coldp/source';
$basedir = '2026-10-16_XR/source';
$files = scandir($basedir);

if ($debug)
{
	$files=['1005.yaml'];
	$files=['100954.yaml'];
	$files=['277842.yaml'];
	//$files=['316677.yaml'];
}

foreach ($files as $filename)
{
	if (preg_match('/\.yaml$/', $filename))
	{	
		$source = Yaml::parseFile($basedir . '/' . $filename, Yaml::PARSE_DATETIME);
		
		if ($debug)
		{
			print_r($source);
		}
		
		// triples
		$triples = array();
		
		$s = 'https://www.catalogueoflife.org/data/dataset/' . $source['key'];
		
		$p = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
		$o = 'https://schema.org/Dataset';
		
		$triples[] = [$s, $p, $o];									
		
		foreach ($source as $key => $value)
		{
			switch ($key)
			{
				case 'doi':
					$p = 'https://schema.org/sameAs';
					$o = 'https://doi.org/' . $value;
					
					$triples[] = [$s, $p, $o];									
					break;
				
				case 'title':
					$p = 'https://schema.org/name';
					$o = '"' . nice_literal($value) . '"';
					
					$triples[] = [$s, $p, $o];
					break;					
				
				/*
					// These can be big blobs of text
				case 'description':
					$p = 'https://schema.org/description';
					$o = '"' . nice_literal($value) . '"';
					
					$triples[] = [$s, $p, $o];									
					break;
				*/
					
				case 'url':
					$p = 'https://schema.org/url';
					$o = nice_uri($value);
					
					$triples[] = [$s, $p, $o];					
					break;
					
					// Many of these images seem to no longer be online :(
				case 'logo':
					$p = 'https://schema.org/image';
					$o = nice_uri($value);
					
					$triples[] = [$s, $p, $o];					
					break;
					
					/*
					// treat these as repeated values so we can search on them
				case 'keyword':
					foreach ($value as $v)
					{
						$p = 'https://schema.org/keywords';
						$o = $o = '"' . nice_literal($v) . '"';
						$triples[] = [$s, $p, $o];
					}
					break;
					*/
										
					// we have set Yaml::PARSE_DATETIME flag so this should be a DateTime object
				case 'issued':
					if (is_object($value))
					{
						$date_value = $value->format('Y-n-j');
					
						$p = 'https://schema.org/datePublished';
						$o = nice_date($date_value);
					
						$triples[] = [$s, $p, $o];
					}
					break;
										
				case 'creator':
				case 'contributor':	
				case 'editor':					
					foreach ($value as $index => $agent)
					{
						$agent_id = agent_to_triples($triples, $s, $agent);

						// link to dataset (now that we have agent id
						$p = 'https://schema.org/' . $key;
						$o = nice_uri($agent_id);
						$triples[] = [$s, $p, $o];																				
					}
					break;
					
				case 'publisher':
					// handle Plazi
					if (isset($value['url']))
					{
						if (preg_match('/plazi.org/', $value['url']))
						{
							if (isset($source['description']) && $source['description'] != '')
							{
								$parts = explode("\n", $source['description']);
								//print_r($parts);
								
								if (preg_match('/This\s+dataset.*((DOI:\s*|doi:\s*|https?:\/\/(dx\.)?doi.org\/)(?<doi>10\.[0-9]{4,}(?:\.[0-9]+)*(?:\/|%2F)(?:(?![\"&\'])\S)+))/', $parts[0], $m))
								{
									//print_r($m);
									
									$doi = $m['doi'];
									
									// clean
									$doi = preg_replace('/[,]$/', '', $doi);
									$doi = strtolower($doi);
									
									$p = 'https://schema.org/isBasedOn';
									$o = nice_uri('https://doi.org/' . $doi);
									$triples[] = [$s, $p, $o];																												
								}							
							}
						}
					}
					break;
						
				default:
					break;
			}
		}
		
		$output = dump_triples($triples);
		
		echo $output . "\n";
	}
}

?>
