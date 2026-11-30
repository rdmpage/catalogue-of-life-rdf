<?php

error_reporting(E_ALL);

//----------------------------------------------------------------------------------------
// Make a URI play nice with triple store
function nice_uri($uri)
{
	// known errors 
	
	// <https://doi.org/10.3398/064.079.0101> <http://schema.org/citation> <https://doi.org/10.1899/0887-3593(2005)024\%5B0508:biomeu\%5D2.0.co;2> .
	// 10.1899/0887-3593(2005)024\[0508:BIOMEU\]2.0.CO;2
	$uri = str_replace('\[', '[', $uri);
	$uri = str_replace('\]', ']', $uri);
	
	// <https://doi.org/10.1139/gen-2015-0168> <http://schema.org/citation> <https://doi.org/10.1111/j.1471-8286.2007.01678.x. pmid:> .
	$uri = preg_replace('/\.\s+pmid:/', '', $uri);	
	
	// <https://doi.org/10.1007/s10531-023-02686-9> <http://schema.org/citation> <https://doi.org/10.1139/gen-2019-0226%m32502367> .
	$uri = preg_replace('/%m\d+/', '', $uri);
	
	// <https://doi.org/10.1071/is24059> <http://schema.org/citation> <https://doi.org/10.11646/zoosymposia. 2.1.21> .
	$uri = preg_replace('/\s+/', '', $uri);


	$uri = str_replace('[', urlencode('['), $uri);
	$uri = str_replace(']', urlencode(']'), $uri);
	$uri = str_replace('<', urlencode('<'), $uri);
	$uri = str_replace('>', urlencode('>'), $uri);
	
	$uri = str_replace('|', urlencode('|'), $uri);
	
	// cray cray
	// 3234R
	// http://https://www.indexfungorum.org/Names/NamesRecord.asp?RecordID=560001
	$uri = str_replace('http://https://', 'http://', $uri);

	return $uri;
}

//----------------------------------------------------------------------------------------
// Clean up text to play nice with triple stire
function nice_literal($text)
{
	// escape backslashes 
	$text = str_replace('\\', '\\\\', $text);
	
	// remove HTML/XML tags
	$text = strip_tags($text);
	
	// replace newlines
	$text = preg_replace('/\R/u', ' ', $text);	
	
	// clean up spaces
	$text = preg_replace('/\s\s+/', ' ', $text);	
	
	
	// escape double quotes
	$text = str_replace('"', '\"', $text);
	
	return $text;
}


//----------------------------------------------------------------------------------------
// triple stores can do date queries much faster if we use date type.
// $date_value is either a CSL-JSON style array [year, month, day], or
// some variation on a YYYY-MM-DD ISO date string (i.e., could just be a year)
function nice_date($date_value)
{
	if (!is_array($date_value))
	{
		$date_value = explode('-', $date_value);	
	}
	
	// sanity check
	if (is_numeric($date_value[0]))
	{
		$datetype = 'date';
	
		if ( count($date_value ) > 0 ) $year = $date_value [0] ;
		if ( count($date_value ) > 1 ) $month = preg_replace ( '/^0+(..)$/' , '$1' , '00'.$date_value[1] ) ;
		if ( count($date_value ) > 2 ) $day = preg_replace ( '/^0+(..)$/' , '$1' , '00'.$date_value[2] ) ;
		if ( isset($month) and isset($day) )
		{
			$date     = "$year-$month-$day";
			$datetype = 'date';
		}
		else if ( isset($month) )
		{
			$date     = "$year-$month";
			$datetype = 'gYearMonth';				
		}
		else if ( isset($year) ) 
		{
			$date     = "$year";
			$datetype = 'gYear';	
		}
		
		return '"' . $date . '"^^<http://www.w3.org/2001/XMLSchema#' . $datetype . '>';
	}
	else
	{
		// fall back on treating date as a literal string
		return '"' . $date_value . '"';
	}
}

//----------------------------------------------------------------------------------------
// Dump array of triples (each triple is itself an array)
function dump_triples($triples)
{
	$output = '';

	foreach ($triples as $t)
	{	
		$row = array();
		foreach ($t as $element)
		{
			// Is this a URI?
			if (preg_match('/^(https?|urn):/', $element))
			{
				$element = '<' . $element . '>';
			}
		
			$row[] = $element;
		}
	
		$output .= join(" ", $row) . " .\n";
	}		
	
	return $output;
}


//----------------------------------------------------------------------------------------
// Agents are either people or organisations, and may have persistent
// identifiers
function agent_to_triples(&$triples, $base_uri, $agent, $debug = false)
{
	if ($debug)
	{
		$n = count($triples);
	}

	if (is_object($agent))
	{
		$agent = (array)$agent;
	}

	// URI for agent 
	$agent_uri = '';
	
	// ORCID?
	if ($agent_uri == '')
	{
		if (isset($agent['orcid']))
		{
			$agent_uri = 'https://orcid.org/' . $agent['orcid'];
		}	
	}
	
	// ROR?
	if ($agent_uri == '')
	{
		if (isset($agent['rorid']))
		{
			$agent_uri = 'https://ror.org/' . $agent['rorid'];
		}
	}

	// fragment identifier using MD5 hash of object
	if ($agent_uri == '')
	{
		$agent_uri = $base_uri . '#' . md5(json_encode($agent));
	}
	
	if (isset($agent['given']) || isset($agent['family']) || isset($agent['literal']))
	{		
		// person
		$p = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
		$o = 'https://schema.org/Person';
		$triples[] = [$agent_uri , $p, $o];			
		
		$name_parts = [];	
		
		if (isset($agent['given']))
		{		
			$name_parts[] = $agent['given'];
		
			$p = 'https://schema.org/givenName';
			$o = '"' . nice_literal($agent['given']) . '"';
			$triples[] = [$agent_uri , $p, $o];
		}

		if (isset($agent['family']))
		{		
			$name_parts[] = $agent['family'];
			$p = 'https://schema.org/familyName';
			$o = '"' . nice_literal($agent['family']) . '"';
			$triples[] = [$agent_uri , $p, $o];
		}
		
		if (isset($agent['literal']))
		{		
			$p = 'https://schema.org/name';
			$o = '"' . nice_literal($agent['literal']) . '"';
			$triples[] = [$agent_uri , $p, $o];
		}
		else
		{
			$name = join(" ", $name_parts);
			$p = 'https://schema.org/name';
			$o = '"' . nice_literal($name ) . '"';
			$triples[] = [$agent_uri , $p, $o];	
		}
	}	
	elseif (isset($agent['organisation']))
	{
		// organisation
		$p = 'http://www.w3.org/1999/02/22-rdf-syntax-ns#type';
		$o = 'https://schema.org/Organization'; // note the "z"
		$triples[] = [$agent_uri , $p, $o];		
		
		$p = 'https://schema.org/name';
		$o = '"' . nice_literal($agent['organisation']) . '"';
		$triples[] = [$agent_uri , $p, $o];
	}
	
	if ($debug)
	{
		if (count($triples) == $n)
		{
			echo "No triples for this agent\n";
			print_r($agent);
			exit();
		}
	}
	
	return $agent_uri;
}

		



?>