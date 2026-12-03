<?php

namespace Drupal\Tests\fullcalendar_solr\Functional;

use Drupal\views\Entity\View;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the calendar markup, its options, empty results and misconfiguration.
 *
 * @group fullcalendar_solr
 */
#[RunTestsInSeparateProcesses]
class FullCalendarSolrDisplayTest extends FullCalendarSolrTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['block', 'views_ui'];

  /**
   * Tests the default options and the calendar markup.
   */
  public function testDefaults() {
    $this->createEvent('2020-03-15', 2020);
    $this->indexItems();
    $this->createView();

    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $calendar = $this->assertSession()->elementExists('css', '#fullcalendar-solr-fcs-test-page-1');
    $this->assertSame('0', $calendar->getAttribute('fc-solr-index'));
    $this->assertSame('views-view-fullcalendar-solr', trim($calendar->getAttribute('class')));
    $this->assertSession()->elementExists('css', '#fullcalendar-solr-fcs-test-page-1 > .fc-solr-header');
    $this->assertSession()->elementExists('css', '#fullcalendar-solr-fcs-test-page-1 > .fc-solr-calendar');
    // The module's script and the FullCalendar library are attached.
    $this->assertSession()->responseContains('fullcalendar_solr/js/fullcalendar_view.js');
    $this->assertSession()->responseContains('fullcalendar@6.1.5/index.global.min.js');

    $settings = $this->getCalendarSettings();
    $this->assertSame([
      'eventBackgroundColor' => '#24db3f',
      'initialDate' => '2020',
      'initialView' => 'multiMonthYear',
      'multiMonthMaxColumns' => 4,
      'multiMonthMinWidth' => 200,
      'navLinks' => FALSE,
    ], $settings['options']);
    $this->assertSame('All issues for <year>', $settings['headingText']);
    $this->assertFalse($settings['directToItem']);
    $this->assertSame('en', $settings['currentLanguage']);
  }

  /**
   * Tests that the configured options reach the calendar.
   */
  public function testOptions() {
    $this->createEvent('2020-03-15', 2020);
    $this->indexItems();
    $this->createView([
      'heading_text' => 'Issues of <year>',
      'classes' => 'my-calendar other-class',
      'fullcalendar_options' => [
        'eventBackgroundColor' => 'rgb(255,0,0)',
        'multiMonthMaxColumns' => 3,
        'multiMonthMinWidth' => 150,
        'navLinks' => TRUE,
      ],
      'direct_to_item' => TRUE,
    ]);

    $this->drupalGet('calendar/year');
    $this->assertSession()->elementExists('css', '#fullcalendar-solr-fcs-test-page-1.views-view-fullcalendar-solr.my-calendar.other-class');
    $settings = $this->getCalendarSettings();
    $this->assertSame('rgb(255,0,0)', $settings['options']['eventBackgroundColor']);
    $this->assertSame(3, $settings['options']['multiMonthMaxColumns']);
    $this->assertSame(150, $settings['options']['multiMonthMinWidth']);
    $this->assertTrue($settings['options']['navLinks']);
    $this->assertSame('Issues of <year>', $settings['headingText']);
    $this->assertTrue($settings['directToItem']);
  }

  /**
   * Tests a view without results.
   */
  public function testEmptyResults() {
    $this->createView();
    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementNotExists('css', '.views-view-fullcalendar-solr');
    $this->assertArrayNotHasKey('FullCalendarSolr', $this->getDrupalSettings());

    // "Display calendar even if there are no results".
    $this->createView(['no_results' => TRUE]);
    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', '.views-view-fullcalendar-solr .fc-solr-calendar');
    $settings = $this->getCalendarSettings();
    $this->assertSame([], $settings['events']);
    $this->assertSame([], $settings['years']);
    // No year in the path and no years with results: today.
    $this->assertSame(date('Y-m-d'), $settings['options']['initialDate']);
  }

  /**
   * Tests the warnings for a view that isn't set up for the calendar.
   */
  public function testMisconfiguration() {
    $this->createEvent('2020-03-15', 2020);
    $this->indexItems();

    $this->createView(['date_field' => '']);
    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The Date field mapping cannot be empty in FullCalendar Solr format settings.');
    $this->assertSession()->elementNotExists('css', '.fc-solr-calendar');

    $this->createView(['year_field' => '']);
    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The Year field mapping cannot be empty in FullCalendar Solr format settings.');
    $this->assertSession()->elementNotExists('css', '.fc-solr-calendar');

    $this->createView([], 'calendar/all');
    $this->drupalGet('calendar/all');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The view path must contain "year" as the last component.');
    $this->assertSession()->elementNotExists('css', '.fc-solr-calendar');
  }

  /**
   * Tests the calendar as a block on another page.
   *
   * The block links to the page display, so the day view links are built
   * from the page's path.
   */
  public function testBlock() {
    $this->createEvent('2020-03-15', 2020);
    $this->createEvent('2021-03-15', 2021);
    $this->indexItems();
    $this->createView([
      'fullcalendar_options' => ['navLinks' => TRUE],
    ]);
    $this->drupalPlaceBlock('views_block:' . static::VIEW_ID . '-block_1');

    $this->drupalGet('user/login');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', '#fullcalendar-solr-fcs-test-block-1 .fc-solr-calendar');
    $events = $this->getEventsByDate();
    $this->assertSame(['2020-03-15', '2021-03-15'], array_keys($events));
    $this->assertSame(base_path() . 'calendar/day/2020-03-15', $events['2020-03-15']['url']);
    $this->assertSame('2020', $this->getCalendarSettings()['options']['initialDate']);
  }

  /**
   * Tests the style options form and the saved option types.
   */
  public function testOptionsForm() {
    $this->createView();
    $this->drupalLogin($this->drupalCreateUser(['administer views']));

    $path = 'admin/structure/views/nojs/display/' . static::VIEW_ID . '/page_1/style_options';
    $this->drupalGet($path);
    $this->assertSession()->statusCodeEquals(200);
    // Date and item URL come from the view's fields, the year from its
    // contextual filters.
    $this->assertSession()->optionExists('style_options[date_field]', 'field_date');
    $this->assertSession()->optionExists('style_options[date_field]', 'field_item_url');
    $this->assertSession()->optionNotExists('style_options[date_field]', 'field_year');
    $this->assertSession()->optionExists('style_options[year_field]', 'field_year');
    $this->assertSession()->optionNotExists('style_options[year_field]', 'field_date');
    $this->assertSession()->optionExists('style_options[item_url_field]', 'field_item_url');

    $this->submitForm([
      'style_options[heading_text]' => 'Items of <year>',
      'style_options[fullcalendar_options][multiMonthMaxColumns]' => '3',
      'style_options[fullcalendar_options][multiMonthMinWidth]' => '250',
      'style_options[fullcalendar_options][eventBackgroundColor]' => 'red',
      'style_options[fullcalendar_options][navLinks]' => TRUE,
      'style_options[direct_to_item]' => TRUE,
      'style_options[item_url_field]' => 'field_item_url',
      'style_options[no_results]' => TRUE,
      'style_options[classes]' => 'my-calendar',
    ], 'Apply');
    $this->drupalGet('admin/structure/views/view/' . static::VIEW_ID . '/edit/page_1');
    $this->submitForm([], 'Save');
    $this->assertSession()->pageTextContains('The view Calendar has been saved.');

    $options = View::load(static::VIEW_ID)->getDisplay('default')['display_options']['style']['options'];
    $this->assertSame('field_date', $options['date_field']);
    $this->assertSame('field_year', $options['year_field']);
    $this->assertSame('Items of <year>', $options['heading_text']);
    $this->assertSame(3, $options['fullcalendar_options']['multiMonthMaxColumns']);
    $this->assertSame(250, $options['fullcalendar_options']['multiMonthMinWidth']);
    $this->assertSame('red', $options['fullcalendar_options']['eventBackgroundColor']);
    $this->assertTrue($options['fullcalendar_options']['navLinks']);
    $this->assertTrue($options['direct_to_item']);
    $this->assertSame('field_item_url', $options['item_url_field']);
    $this->assertTrue($options['no_results']);
    $this->assertSame('my-calendar', $options['classes']);

    // The saved view renders with them.
    $this->drupalLogout();
    $this->drupalGet('calendar/year');
    $this->assertSession()->elementExists('css', '.views-view-fullcalendar-solr.my-calendar');
    $settings = $this->getCalendarSettings();
    $this->assertSame('Items of <year>', $settings['headingText']);
    $this->assertSame(250, $settings['options']['multiMonthMinWidth']);
    $this->assertTrue($settings['options']['navLinks']);
  }

}
