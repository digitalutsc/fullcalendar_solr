<?php

namespace Drupal\Tests\fullcalendar_solr\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the events and years the calendar style passes to FullCalendar.
 *
 * The style plugin counts the results per date (one event per day) and lists
 * the years that have results with a facet query on the year field. Both go
 * to the JavaScript as JSON strings in drupalSettings.FullCalendarSolr.
 *
 * @group fullcalendar_solr
 */
#[RunTestsInSeparateProcesses]
class FullCalendarSolrEventsTest extends FullCalendarSolrTestBase {

  /**
   * Tests one event per date with the number of results on that date.
   */
  public function testEventsPerDate() {
    $this->createEvent('2020-03-15', 2020);
    $this->createEvent('2020-03-15', 2020);
    // A date with a time counts on its day.
    $this->createEvent('2020-03-15T23:10:00', 2020);
    $this->createEvent('2020-07-04T10:30:00', 2020);
    // A year-only date counts on January 1st.
    $this->createEvent('2021', 2021);
    $this->createEvent('2019-12-31', 2019);
    $this->indexItems();
    $this->createView();

    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementExists('css', 'div.views-view-fullcalendar-solr .fc-solr-calendar');

    $this->assertSame([
      '2019-12-31' => ['id' => '2019-12-31', 'start' => '2019-12-31', 'count' => 1],
      '2020-03-15' => ['id' => '2020-03-15', 'start' => '2020-03-15', 'count' => 3],
      '2020-07-04' => ['id' => '2020-07-04', 'start' => '2020-07-04', 'count' => 1],
      '2021-01-01' => ['id' => '2021-01-01', 'start' => '2021-01-01', 'count' => 1],
    ], $this->getEventsByDate());

    $settings = $this->getCalendarSettings();
    $this->assertSame(['2019', '2020', '2021'], $settings['years']);
    // Without a year in the path, the calendar opens on the earliest year.
    $this->assertSame('2019', $settings['options']['initialDate']);
  }

  /**
   * Tests a year in the path: its events, but every year in the dropdown.
   */
  public function testYearInPath() {
    $this->createEvent('2019-05-01', 2019);
    $this->createEvent('2020-03-15', 2020);
    $this->createEvent('2021-01-02', 2021);
    $this->indexItems();
    $this->createView();

    $this->drupalGet('calendar/year/2020');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(['2020-03-15'], array_keys($this->getEventsByDate()));
    $settings = $this->getCalendarSettings();
    // The year facet ignores the year contextual filter.
    $this->assertSame(['2019', '2020', '2021'], $settings['years']);
    $this->assertSame('2020', $settings['options']['initialDate']);

    // A year with no results still opens the calendar on that year when the
    // calendar is shown without results.
    $this->createView(['no_results' => TRUE]);
    $this->drupalGet('calendar/year/1999');
    $this->assertSession()->statusCodeEquals(200);
    $settings = $this->getCalendarSettings();
    $this->assertSame([], $settings['events']);
    $this->assertSame(['2019', '2020', '2021'], $settings['years']);
    $this->assertSame('1999', $settings['options']['initialDate']);
  }

  /**
   * Tests that the year list keeps the view's other filters.
   */
  public function testYearsRespectFilters() {
    $this->createEvent('2020-03-15', 2020);
    // Unpublished: excluded by the view's status filter.
    $this->createEvent('2018-01-01', 2018, NULL, FALSE);
    // No year value: not a year in the list.
    $this->createEvent('2017-06-01', NULL);
    $this->indexItems();
    $this->createView();

    $this->drupalGet('calendar/year');
    $this->assertSame(['2017-06-01', '2020-03-15'], array_keys($this->getEventsByDate()));
    $this->assertSame(['2020'], $this->getCalendarSettings()['years']);
  }

  /**
   * Tests results whose date is empty or can't be parsed.
   *
   * They are left out of the calendar. An unparseable date also shows a
   * message naming it.
   */
  public function testMissingAndInvalidDates() {
    $this->createEvent('2020-03-15', 2020);
    $this->createEvent(NULL, 2020);
    $this->createEvent('not a date', 2020);
    // An EDTF date with unspecified digits isn't a PHP date.
    $this->createEvent('2020-05-XX', 2020);
    $this->createEvent('<b>2020-08-01</b>', 2020);
    $this->indexItems();
    $this->createView();

    $this->drupalGet('calendar/year');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame(['2020-03-15'], array_keys($this->getEventsByDate()));
    $this->assertSession()->pageTextContains('The date "not a date" does not conform to a PHP supported date and time format.');
    $this->assertSession()->pageTextContains('The date "2020-05-XX" does not conform');
    // The date is rendered escaped, so the tags are text, not markup.
    $this->assertSession()->pageTextContains('The date "<b>2020-08-01</b>" does not conform');
    $this->assertSession()->pageTextNotContains('&lt;b&gt;');
    $this->assertSession()->responseNotContains('<b>2020-08-01</b>');
  }

  /**
   * Tests the links to the day view and to single items.
   */
  public function testNavLinks() {
    $this->createEvent('2020-03-15', 2020, '/node/1');
    $this->createEvent('2020-03-15', 2020, '/node/2');
    $this->createEvent('2020-04-01', 2020, '/node/3?a=1&b=2');
    $this->createEvent('2020-05-01', 2020);
    $this->indexItems();

    // Without navigation links, events have no URL.
    $this->createView();
    $this->drupalGet('calendar/year/2020');
    foreach ($this->getEventsByDate() as $event) {
      $this->assertArrayNotHasKey('url', $event);
    }

    // Navigation links go to the day view: the view path with "day" instead
    // of "year", then the date.
    $this->createView([
      'fullcalendar_options' => ['navLinks' => TRUE],
    ]);
    $this->drupalGet('calendar/year/2020');
    $day = base_path() . 'calendar/day/';
    $urls = array_column($this->getEventsByDate(), 'url', 'start');
    $this->assertSame([
      '2020-03-15' => $day . '2020-03-15',
      '2020-04-01' => $day . '2020-04-01',
      '2020-05-01' => $day . '2020-05-01',
    ], $urls, json_encode($urls));

    // The same without a year in the path.
    $this->drupalGet('calendar/year');
    $urls = array_column($this->getEventsByDate(), 'url', 'start');
    $this->assertSame($day . '2020-03-15', $urls['2020-03-15']);

    // With "Link to item", a date with one result links to that item: the
    // plain text of the item URL field. Dates with several results still go
    // to the day view.
    $this->createView([
      'fullcalendar_options' => ['navLinks' => TRUE],
      'direct_to_item' => TRUE,
    ]);
    $this->drupalGet('calendar/year/2020');
    $settings = $this->getCalendarSettings();
    $this->assertTrue($settings['directToItem']);
    $urls = array_column($this->getEventsByDate(), 'url', 'start');
    $this->assertSame([
      '2020-03-15' => $day . '2020-03-15',
      '2020-04-01' => '/node/3?a=1&b=2',
      '2020-05-01' => '',
    ], $urls, json_encode($urls));
  }

  /**
   * Tests that an item URL with a dangerous protocol isn't passed on.
   *
   * The JavaScript opens the item URL with window.open(), so a "javascript:"
   * URL from an indexed field would run script on the site.
   */
  public function testItemUrlDangerousProtocol() {
    $this->createEvent('2020-03-15', 2020, 'javascript:alert(document.domain)');
    $this->createEvent('2020-04-01', 2020, 'https://example.com/item?id=1');
    $this->indexItems();
    $this->createView([
      'fullcalendar_options' => ['navLinks' => TRUE],
      'direct_to_item' => TRUE,
    ]);

    $this->drupalGet('calendar/year/2020');
    $urls = array_column($this->getEventsByDate(), 'url', 'start');
    $this->assertStringNotContainsString('javascript:', $urls['2020-03-15']);
    $this->assertSame('https://example.com/item?id=1', $urls['2020-04-01']);
  }

}
