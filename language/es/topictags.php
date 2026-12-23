<?php
/**
*
* @package phpBB Extension - RH Topic Tags
* @copyright (c) 2014 Robet Heim
* @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
*
*/

if (!defined('IN_PHPBB'))
{
	exit;
}

if (empty($lang) || !is_array($lang))
{
	$lang = array();
}

$lang = array_merge($lang, array(
	'RH_TOPICTAGS'						=> 'Etiquetas',

	'RH_TOPICTAGS_TAGCLOUD'				=> 'Nube de etiquetas',

	'RH_TOPICTAGS_ALLOWED_TAGS'			=> 'Etiquetas permitidas:',
	'RH_TOPICTAGS_WHITELIST_EXP'		=> 'Sólo estas etiquetas están permitidas:',

	'RH_TOPICTAGS_SEARCH_HEADER_OR'		=> 'Búsqueda de temas con cualquiera de estas etiquetas: %s',
	'RH_TOPICTAGS_SEARCH_HEADER_AND'	=> 'Búsqueda de temas con todas estas etiquetas: %s',
	'RH_TOPICTAGS_SEARCH_IGNORED_TAGS'	=> 'Las siguientes etiquetas han sido ignoradas, porque no son válidas: %s',

	'RH_TOPICTAGS_NO_TOPICS_FOR_TAG_OR'		=> 'No hay temas etiquetados con cualquiera de estas etiquetas:  %s',
	'RH_TOPICTAGS_NO_TOPICS_FOR_TAG_AND'	=> 'No hay temas etiquetados con estas etiquetas: %s',
	'RH_TOPICTAGS_ONE_TOPIC'				=> '1 tema',

	'RH_TOPICTAGS_TAGS_INVALID'			=> 'Las siguientes etiquetas no son válidas: %s',

	'RH_TOPICTAGS_DISPLAYING_TOTAL_ALL'	=> 'Mostrando todas las etiquetas.',

	'RH_TOPICTAGS_DISPLAYING_TOTAL'	=> array(
		0 => 'No hay etiquetas, todavía,',
		1 => 'Mostrando el TOP %d etiqueta.',
		2 => 'Mostrando las TOP %d etiquetas.',
	),

	'RH_TOPICTAGS_SELECTED'			=> 'Etiquetas seleccionadas',
	'RH_TOPICTAGS_REMOVE_TAG'		=> 'Quitar la etiqueta %s de esta búsqueda',
	'RH_TOPICTAGS_NARROW_BY'		=> 'Filtrar por otra etiqueta',
	'RH_TOPICTAGS_ADD_TAG'			=> 'Requerir también la etiqueta %s',
	'RH_TOPICTAGS_NARROW_DISABLED'	=> 'La etiqueta %s ya está en todos los temas de estos resultados, por lo que no acotaría la búsqueda',
	'RH_TOPICTAGS_CLEAR_ALL_TAGS'	=> 'Borrar etiquetas',
	'RH_TOPICTAGS_CLEAR_ALL_TAGS_TITLE' => 'Borrar todas las etiquetas seleccionadas',
));
