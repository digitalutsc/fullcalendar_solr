<?php

namespace Drupal\Tests\fullcalendar_solr\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\search_api\Entity\Index;
use Drupal\search_api\Entity\Server;
use Drupal\Tests\BrowserTestBase;
use Drupal\views\Entity\View;

/**
 * Base class for tests that render a FullCalendar Solr view.
 *
 * The view runs on a Search API index on the database backend (search_api_db),
 * which supports the "search_api_facets" feature the year list needs, so no
 * Solr server is required. The index holds "event" nodes with a string date
 * field, an integer year field and a string item URL field.
 */
abstract class FullCalendarSolrTestBase extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'field',
    'views',
    'search_api',
    'search_api_db',
    'fullcalendar_solr',
  ];

  /**
   * The ID of the test view.
   */
  protected const VIEW_ID = 'fcs_test';

  /**
   * The ID of the test index.
   */
  protected const INDEX_ID = 'fcs_index';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // A content type without a body field.
    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();
    $this->createField('field_date', 'string');
    $this->createField('field_year', 'integer');
    $this->createField('field_item_url', 'string');

    Server::create([
      'id' => 'fcs_server',
      'name' => 'Database server',
      'backend' => 'search_api_db',
      'backend_config' => [
        'database' => 'default:default',
        'min_chars' => 3,
        'matching' => 'words',
      ],
    ])->save();

    $fields = [
      'field_date' => 'string',
      'field_year' => 'integer',
      'field_item_url' => 'string',
      'status' => 'boolean',
    ];
    $field_settings = [];
    foreach ($fields as $field_name => $type) {
      $field_settings[$field_name] = [
        'label' => $field_name,
        'type' => $type,
        'datasource_id' => 'entity:node',
        'property_path' => $field_name,
      ];
    }
    Index::create([
      'id' => static::INDEX_ID,
      'name' => 'Calendar index',
      'server' => 'fcs_server',
      'datasource_settings' => [
        'entity:node' => [],
      ],
      'tracker_settings' => [
        'default' => [],
      ],
      'field_settings' => $field_settings,
      'options' => [
        'index_directly' => FALSE,
        'cron_limit' => 50,
      ],
    ])->save();
  }

  /**
   * Adds a field to the "event" content type.
   *
   * @param string $field_name
   *   The field name.
   * @param string $type
   *   The field type.
   */
  protected function createField(string $field_name, string $type): void {
    FieldStorageConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'type' => $type,
    ])->save();
    FieldConfig::create([
      'field_name' => $field_name,
      'entity_type' => 'node',
      'bundle' => 'event',
      'label' => $field_name,
    ])->save();
  }

  /**
   * Creates an event node; call ::indexItems() before searching.
   *
   * @param string|null $date
   *   The date string, or NULL for none.
   * @param int|null $year
   *   The year, or NULL for none.
   * @param string|null $url
   *   The item URL, or NULL for none.
   * @param bool $published
   *   Whether the node is published.
   *
   * @return \Drupal\node\NodeInterface
   *   The node.
   */
  protected function createEvent(?string $date, ?int $year, ?string $url = NULL, bool $published = TRUE): NodeInterface {
    $node = Node::create([
      'type' => 'event',
      'title' => 'Event ' . $this->randomMachineName(),
      'field_date' => $date,
      'field_year' => $year,
      'field_item_url' => $url,
      'status' => $published,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Indexes all tracked items.
   */
  protected function indexItems(): void {
    Index::load(static::INDEX_ID)->indexItems();
  }

  /**
   * Creates the test view: a page at /calendar/year.
   *
   * It shows the date and item URL fields, has an optional year contextual
   * filter (all years when the URL has none) and lists published items only.
   *
   * @param array $style_options
   *   Style options that override the defaults.
   * @param string $path
   *   The page path.
   */
  protected function createView(array $style_options = [], string $path = 'calendar/year'): void {
    $table = 'search_api_index_' . static::INDEX_ID;
    $style_options += [
      'date_field' => 'field_date',
      'year_field' => 'field_year',
      'item_url_field' => 'field_item_url',
    ];
    View::load(static::VIEW_ID)?->delete();
    $field = [
      'table' => $table,
      'plugin_id' => 'search_api_field',
    ];
    View::create([
      'id' => static::VIEW_ID,
      'label' => 'Calendar',
      'base_table' => $table,
      'base_field' => 'search_api_id',
      'display' => [
        'default' => [
          'id' => 'default',
          'display_plugin' => 'default',
          'display_title' => 'Default',
          'position' => 0,
          'display_options' => [
            'access' => ['type' => 'none', 'options' => []],
            'cache' => ['type' => 'none', 'options' => []],
            'query' => [
              'type' => 'search_api_query',
              'options' => ['skip_access' => TRUE],
            ],
            'pager' => ['type' => 'none', 'options' => ['offset' => 0]],
            'style' => [
              'type' => 'fullcalendar_solr',
              'options' => $style_options,
            ],
            'row' => ['type' => 'fields', 'options' => []],
            'fields' => [
              'field_date' => [
                'id' => 'field_date',
                'field' => 'field_date',
              ] + $field,
              'field_item_url' => [
                'id' => 'field_item_url',
                'field' => 'field_item_url',
              ] + $field,
            ],
            'arguments' => [
              'field_year' => [
                'id' => 'field_year',
                'table' => $table,
                'field' => 'field_year',
                'plugin_id' => 'search_api',
                'default_action' => 'ignore',
              ],
            ],
            'filters' => [
              'status' => [
                'id' => 'status',
                'table' => $table,
                'field' => 'status',
                'plugin_id' => 'search_api_boolean',
                'value' => '1',
              ],
            ],
          ],
        ],
        'page_1' => [
          'id' => 'page_1',
          'display_plugin' => 'page',
          'display_title' => 'Page',
          'position' => 1,
          'display_options' => ['path' => $path],
        ],
        'block_1' => [
          'id' => 'block_1',
          'display_plugin' => 'block',
          'display_title' => 'Block',
          'position' => 2,
          'display_options' => [],
        ],
      ],
    ])->save();
    $this->container->get('router.builder')->rebuild();
  }

  /**
   * Returns the calendar settings the page passes to the JavaScript.
   *
   * @return array
   *   The first FullCalendarSolr drupalSettings entry, with "events" and
   *   "years" decoded from JSON.
   */
  protected function getCalendarSettings(): array {
    $settings = $this->getDrupalSettings();
    $this->assertArrayHasKey('FullCalendarSolr', $settings);
    $calendar = $settings['FullCalendarSolr'][0];
    $calendar['events'] = json_decode($calendar['events'], TRUE);
    $calendar['years'] = json_decode($calendar['years'], TRUE);
    return $calendar;
  }

  /**
   * Returns the calendar events keyed by date.
   *
   * @return array
   *   The events, keyed by their "start" date.
   */
  protected function getEventsByDate(): array {
    $events = [];
    foreach ($this->getCalendarSettings()['events'] as $event) {
      $events[$event['start']] = $event;
    }
    ksort($events);
    return $events;
  }

}
