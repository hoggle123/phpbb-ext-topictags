<?php
/**
*
* @package phpBB Extension - RH Topic Tags
* @copyright (c) 2014 Robet Heim
* @license http://opensource.org/licenses/gpl-2.0.php GNU General Public License v2
*
*/

namespace robertheim\topictags\event;

/**
* @ignore
*/
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use robertheim\topictags\prefixes;
use robertheim\topictags\permissions;

/**
* Event listener
*/
class main_listener implements EventSubscriberInterface
{

	public static function getSubscribedEvents()
	{
		return array(
			'core.user_setup'                                => 'load_language_on_setup',
			'core.page_header'                               => 'page_header',
			'core.index_modify_page_title'                   => 'index_modify_page_title',
			'core.modify_posting_parameters'                 => 'modify_posting_parameters',
			'core.posting_modify_template_vars'              => 'posting_modify_template_vars',
			'core.viewforum_modify_topicrow'                 => 'viewforum_modify_topicrow',
			'robertheim.topictags.viewforum_modify_topicrow' => 'viewforum_modify_topicrow',
			'core.viewtopic_assign_template_vars_before'     => 'viewtopic_assign_template_vars_before',
			'core.search_modify_tpl_ary'                     => 'search_modify_tpl_ary',
			'core.submit_post_end'                           => 'submit_post_end',
			'core.delete_topics_before_query'                => 'delete_topics_before_query',
		);
	}

	/** @var \phpbb\config\config */
	protected $config;

	/** @var \robertheim\topictags\service\tags_manager */
	protected $tags_manager;

	/** @var \phpbb\controller\helper */
	protected $helper;

	/** @var \phpbb\request\request */
	protected $request;

	/** @var \phpbb\user */
	protected $user;

	/** @var \phpbb\template\template */
	protected $template;

	/** @var \phpbb\auth\auth */
	protected $auth;

	/** @var \robertheim\topictags\service\tagcloud_manager */
	protected $tagcloud_manager;

	/** @var \robertheim\topictags\service\tag_filter */
	protected $tag_filter;

	/**
	 * Constructor
	 */
	public function __construct(
							\phpbb\config\config $config,
							\robertheim\topictags\service\tags_manager $tags_manager,
							\phpbb\controller\helper $helper,
							\phpbb\request\request $request,
							\phpbb\user $user,
							\phpbb\template\template $template,
							\phpbb\auth\auth $auth,
							\robertheim\topictags\service\tagcloud_manager $tagcloud_manager,
							\robertheim\topictags\service\tag_filter $tag_filter
	)
	{
		$this->config = $config;
		$this->tags_manager = $tags_manager;
		$this->helper = $helper;
		$this->request = $request;
		$this->user = $user;
		$this->template = $template;
		$this->auth = $auth;
		$this->tagcloud_manager = $tagcloud_manager;
		$this->tag_filter = $tag_filter;
	}

	/**
	 * Reads all tags from request variable 'rh_topictags' and splits them by the separator (default: comma (',')) and trims them.
	 * NOTE: These tags might be dirty!
	 *
	 * @return array of dirty tags
	 */
	private function get_tags_from_post_request()
	{
		$tags_string = utf8_normalize_nfc($this->request->variable('rh_topictags', '', true));
		$tags_string = rawurldecode(base64_decode($tags_string));

		if ('' === $tags_string)
		{
			return array();
		}

		$tagsJson = json_decode($tags_string, true);
		$tags = array();

		for ($i = 0, $count = sizeof($tagsJson); $i<$count; $i++)
		{
			$tags[] = trim($tagsJson[$i]['text']);
		}

		return $tags;
	}

	/**
	 * Event: core.load_language_on_setup
	 */
	public function load_language_on_setup($event)
	{
		$lang_set_ext = $event['lang_set_ext'];
		$lang_set_ext[] = array(
			'ext_name' => 'robertheim/topictags',
			'lang_set' => 'topictags',
		);
		$event['lang_set_ext'] = $lang_set_ext;
	}

	/**
	 * Event: core.page_header
	 * Tag cloud URL for pages that are not the index (search form, etc.).
	 */
	public function page_header($event)
	{
		$this->template->assign_var('RH_TOPICTAGS_TAGCLOUD_LINK', $this->helper->route('robertheim_topictags_controller'));
	}

	/**
	 * Event: core.index_modify_page_title
	 */
	public function index_modify_page_title($event)
	{
		if ($this->config[prefixes::CONFIG . '_display_tagcloud_on_index'])
		{
			$this->template->assign_vars(array(
				'RH_TOPICTAGS_DISPLAY_TAGCLOUD_ON_INDEX'	=> true,
				'RH_TOPICTAGS_TAGCLOUD_LINK'				=> $this->helper->route('robertheim_topictags_controller'),
			));
			$this->tagcloud_manager->assign_tagcloud_to_template();
		}
	}

	/**
	 * Event: core.modify_posting_parameters
	 *
	 * Validate the tags and create an error if any tag is invalid.
	 */
	public function modify_posting_parameters($event)
	{
		if ($this->auth->acl_gets(permissions::USE_TAGS, permissions::ADMIN_EDIT_TAGS, permissions::MOD_EDIT_TAGS))
		{

			$data = $event->get_data();
			$tags = $this->get_tags_from_post_request();

			$all_tags = $this->tags_manager->split_valid_tags($tags);
			$invalid_tags = $all_tags['invalid'];

		if (sizeof($invalid_tags))
			{
				$this->user->add_lang_ext('robertheim/topictags', 'topictags');
				$data['error'][] = $this->user->lang('RH_TOPICTAGS_TAGS_INVALID', join(', ', $invalid_tags));
			}

			$event->set_data($data);
		}
	}

	/**
	 * Event: core.postingsubmit_post_end
	 *
	 * After a posting we assign the tags to the topic
	 */
	public function submit_post_end($event)
	{
		if ($this->auth->acl_gets(permissions::USE_TAGS, permissions::ADMIN_EDIT_TAGS, permissions::MOD_EDIT_TAGS))
		{
			$event_data = $event->get_data();
			$data = $event_data['data'];
			$mode = $event_data['mode'];
			if ($this->is_new_topic($mode) || $this->is_edit_first_post($mode, $data))
			{
				$tags = $this->get_tags_from_post_request();
				$all_tags = $this->tags_manager->split_valid_tags($tags);
				$valid_tags = $all_tags['valid'];
				// Stamp the editor. 0 is reserved for the auto-tagger, which does not come through here.
			$user_id = (int) $this->user->data['user_id'];
			$this->tags_manager->assign_tags_to_topic($data['topic_id'], $valid_tags, $user_id);
			}
		}
	}

	/**
	 * Event: core.posting_modify_template_vars
	 *
	 * Send the tags on edits or preview to the template
	 *
	 * @param $event
	 */
	public function posting_modify_template_vars($event)
	{
		if ($this->auth->acl_gets(permissions::USE_TAGS, permissions::ADMIN_EDIT_TAGS, permissions::MOD_EDIT_TAGS))
		{
			$data = $event->get_data();
			$forum_id = $data['forum_id'];

			if (!$this->tags_manager->is_tagging_enabled_in_forum($forum_id))
			{
				return;
			}

			$topic_id = false;

			if (empty($data['mode']) || $data['mode'] == 'reply')
			{
				return;
			}

			$mode = $data['mode'];

			if (!empty($data['post_data']['topic_id']))
			{
				$topic_id = $data['post_data']['topic_id'];
			}

			$is_edit_first_post = $topic_id && $this->is_edit_first_post($mode, $data['post_data']);
			if ($this->is_new_topic($mode) || $is_edit_first_post)
			{
				$page_data = $this->get_template_data_for_topic($topic_id, $is_edit_first_post);
				$data['page_data'] = array_merge($data['page_data'], $page_data);
				$event->set_data($data);
			}
		}
	}

	private function is_new_topic($mode)
	{
		return $is_new_topic = $mode == 'post';
	}

	private function is_edit_first_post($mode, array $post_data)
	{
		$post_id = $topic_first_post_id = false;
		if (!empty($post_data['topic_first_post_id']))
		{
			$topic_first_post_id = $post_data['topic_first_post_id'];
		}
		if (!empty($post_data['post_id']))
		{
			$post_id = $post_data['post_id'];
		}
		return $mode == 'edit' && $post_id && $post_id == $topic_first_post_id;
	}

	private function get_template_data_for_topic($topic_id, $is_edit_first_post)
	{
		$page_data = array();
		$page_data['RH_TOPICTAGS_SHOW_FIELD'] = true;

		$tags = array();
		if ($this->request->is_set_post('rh_topictags'))
		{
			$tags = $this->get_tags_from_post_request();
		}
		else if ($is_edit_first_post)
		{
			$tags = $this->tags_manager->get_assigned_tags($topic_id);
		}

		$page_data['RH_TOPICTAGS'] = base64_encode(rawurlencode(json_encode($tags)));

		$page_data['RH_TOPICTAGS_ALLOWED_TAGS_REGEX'] = $this->config[prefixes::CONFIG . '_allowed_tags_regex'];
		$page_data['RH_TOPICTAGS_CONVERT_SPACE_TO_MINUS'] = $this->config[prefixes::CONFIG . '_convert_space_to_minus'] ? 'true' : 'false';

		$page_data['S_RH_TOPICTAGS_WHITELIST_ENABLED'] = $this->config[prefixes::CONFIG . '_whitelist_enabled'];

		if ($this->config[prefixes::CONFIG . '_whitelist_enabled'])
		{
			$page_data['S_RH_TOPICTAGS_WHITELIST_ENABLED'] = true;
			$tags = $this->tags_manager->get_whitelist_tags();
			for ($i = 0, $size = sizeof($tags); $i < $size; $i++)
			{
				$this->template->assign_block_vars('rh_topictags_whitelist', array(
					'LINK' => '#',
					'NAME' => $tags[$i],
				));
			}
		}
		else
		{
			$page_data['RH_TOPICTAGS_ALLOWED_TAGS_EXP'] = $this->config[prefixes::CONFIG . '_allowed_tags_exp_for_users'];
		}
		$page_data['S_RH_TOPICTAGS_INCLUDE_NG_TAGS_INPUT'] = true;
		$page_data['S_RH_TOPICTAGS_INCLUDE_CSS'] = true;
		return $page_data;
	}

	public function viewforum_modify_topicrow($event)
	{
		if ($this->config[prefixes::CONFIG.'_display_tags_in_viewforum'])
		{
			$data = $event->get_data();
			$topic_id = (int) $data['row']['topic_id'];
			$forum_id = (int) $data['row']['forum_id'];

			if ($this->tags_manager->is_tagging_enabled_in_forum($forum_id))
			{
				$tags = $this->tags_manager->get_assigned_tags($topic_id);
				if (!empty($tags))
				{
					$this->assign_tags_to_template('rh_tags_tmp', $tags);
					$this->template->assign_var('S_RH_TOPICTAGS_INCLUDE_CSS', true);
					$rendered_tags = $this->template->assign_display('@robertheim_topictags/small_tag.html');
					$this->template->destroy_block_vars('rh_tags_tmp');

					$data['topic_row']['RH_TOPICTAGS_TAGS'] = $rendered_tags;

					$event->set_data($data);
				}
			}
		}
	}

	private function assign_tags_to_template($block_name, array $tags)
	{
		$mode = $this->tag_filter->get_search_mode();
		$casesensitive = $this->tag_filter->is_casesensitive();
		$has_filter = !empty($this->tag_filter->get_search_tags());

		foreach ($tags as $tag)
		{
			$selected = $this->tag_filter->is_selected($tag);
			$next = $this->tag_filter->toggle_tag($tag);
			if (!empty($next))
			{
				$params = array(
					'tags'	=> implode(',', $next),
				);
				if ($has_filter && $mode !== 'AND')
				{
					$params['mode'] = $mode;
				}
				if ($has_filter && $casesensitive)
				{
					$params['casesensitive'] = 'true';
				}
				$link = $this->helper->route('robertheim_topictags_show_tag_controller', $params);
			}
			else
			{
				$link = $this->helper->route('robertheim_topictags_controller');
			}

			$title = '';
			if ($has_filter)
			{
				$title = $selected
					? $this->user->lang('RH_TOPICTAGS_REMOVE_TAG', $tag)
					: $this->user->lang('RH_TOPICTAGS_ADD_TAG', $tag);
			}

			$this->template->assign_block_vars($block_name, array (
				'NAME'		=> $tag,
				'LINK'		=> $link,
				'S_SELECTED'	=> $selected,
				'TITLE'		=> $title,
			));
		}
	}

	public function viewtopic_assign_template_vars_before($event)
	{
		$data = $event->get_data();
		$topic_id = (int) $data['topic_id'];
		$forum_id = (int) $data['forum_id'];

		if ($this->tags_manager->is_tagging_enabled_in_forum($forum_id))
		{
			$tags = $this->tags_manager->get_assigned_tags($topic_id);
			if (!empty($tags))
			{
				$this->assign_tags_to_template('rh_topic_tags', $tags);
				$this->template->assign_vars(array(
					'RH_TOPICTAGS_SHOW'	=> true,
					'META'				=> '<meta name="keywords" content="' . join(', ', $tags) . '">',
				));
				$this->template->assign_var('S_RH_TOPICTAGS_INCLUDE_CSS', true);
			}
		}
	}

	/**
	 * Event: core.search_modify_tpl_ary
	 *
	 * Add the tags of a topic to the search-result row (topic view) for the
	 * built-in "Active Topics" search and for keyword searches in topics mode.
	 * Post lists ("Posts" mode) and all other search types are left unchanged.
	 *
	 * @param $event
	 */
	public function search_modify_tpl_ary($event)
	{
		if (!$this->config[prefixes::CONFIG . '_display_tags_in_viewforum'])
		{
			return;
		}

		$data = $event->get_data();

		// tags belong to topics: only enhance the topic list,
		// never the post list of a keyword search
		if ($data['show_results'] !== 'topics')
		{
			return;
		}

		// restrict the enhancement to the "Active Topics" search (search_id=active_topics)
		// and to plain keyword searches (no search_id, but keywords given)
		$search_id = $this->request->variable('search_id', '');
		$keywords = trim($this->request->variable('keywords', '', true));
		if (!($search_id === 'active_topics' || ($search_id === '' && $keywords !== '')))
		{
			return;
		}

		$topic_id = (int) $data['row']['topic_id'];
		$forum_id = (int) $data['row']['forum_id'];

		if ($this->tags_manager->is_tagging_enabled_in_forum($forum_id))
		{
			$tags = $this->tags_manager->get_assigned_tags($topic_id);
			if (!empty($tags))
			{
				$this->assign_tags_to_template('rh_tags_tmp', $tags);
				$this->template->assign_var('S_RH_TOPICTAGS_INCLUDE_CSS', true);
				$rendered_tags = $this->template->assign_display('@robertheim_topictags/small_tag.html');
				$this->template->destroy_block_vars('rh_tags_tmp');

				$data['tpl_ary']['RH_TOPICTAGS_TAGS'] = $rendered_tags;

				$event->set_data($data);
			}
		}
	}

	public function delete_topics_before_query($event)
	{
		$data = $event->get_data();
		$topic_ids = $data['topic_ids'];
		$this->tags_manager->remove_all_tags_from_topics($topic_ids, true);
	}
}
