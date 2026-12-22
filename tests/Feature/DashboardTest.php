<?php

namespace AndreasElia\Analytics\Tests\Feature;

use AndreasElia\Analytics\Database\Factories\PageViewFactory;
use AndreasElia\Analytics\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        PageViewFactory::new()->count(2)->create([
            'session' => 'abc123',
        ]);

        $this->travelTo(now()->subDay(), function () {
            PageViewFactory::new()->create();
        });

        $this->travelTo(now()->subDays(5), function () {
            PageViewFactory::new()->count(2)
                ->sequence(
                    ['uri' => '/test1'],
                    ['uri' => '/test2']
                )
                ->create(['session' => 'foo']);
        });

        $this->travelTo(now()->subWeeks(3), function () {
            PageViewFactory::new()->create();
        });
    }

    #[Test]
    public function it_can_get_data_from_today()
    {
        $this->get('analytics')
            ->assertViewHas('period', 'today')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 1,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 2,
                ],
            ]);
    }

    #[Test]
    public function it_can_get_data_from_yesterday()
    {
        $this->get(route('analytics', ['period' => 'yesterday']))
            ->assertViewHas('period', 'yesterday')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 1,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 1,
                ],
            ]);
    }

    #[Test]
    public function it_can_get_data_for_1_week()
    {
        $this->get(route('analytics', ['period' => '1_week']))
            ->assertViewHas('period', '1_week')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 3,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 5,
                ],
            ]);
    }

    #[Test]
    public function it_can_get_data_for_30_days()
    {
        $this->get(route('analytics', ['period' => '30_days']))
            ->assertViewHas('period', '30_days')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 4,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 6,
                ],
            ]);
    }

    #[Test]
    public function it_can_get_data_for_30_days_filtered_by_uri()
    {
        $this->get(route('analytics', [
            'period' => '30_days',
            'uri' => '/test1',
        ]))
            ->assertViewHas('period', '30_days')
            ->assertViewHas('uri', '/test1')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 1,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 1,
                ],
            ]);
    }

    #[Test]
    public function page_views_without_a_country_are_left_out_of_the_users_card()
    {
        $before = $this->get('analytics')->viewData('users');

        PageViewFactory::new()->create(['country' => null]);
        PageViewFactory::new()->create(['country' => '']);
        PageViewFactory::new()->create(['country' => 'en']);
        PageViewFactory::new()->create(['country' => 'en-en']);

        $users = $this->get('analytics')->viewData('users');

        $this->assertTrue($users->every(fn ($row) => $row->country !== null && $row->country !== ''));
        $this->assertEquals($before->pluck('users', 'country'), $users->pluck('users', 'country'));
    }

    #[Test]
    public function page_views_without_a_session_are_not_counted_as_unique_users()
    {
        PageViewFactory::new()->count(2)->create([
            'session' => null,
        ]);

        $this->get('analytics')
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 1,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 4,
                ],
            ]);
    }

    #[Test]
    public function it_falls_back_to_today_for_an_invalid_period()
    {
        $today = [
            [
                'key' => 'Unique Users',
                'value' => 1,
            ],
            [
                'key' => 'Page Views',
                'value' => 2,
            ],
        ];

        $this->get(route('analytics', ['period' => 'foo']))
            ->assertOk()
            ->assertViewHas('period', 'today')
            ->assertViewHas('stats', $today);

        $this->get(route('analytics', ['period' => ['1_week']]))
            ->assertOk()
            ->assertViewHas('period', 'today')
            ->assertViewHas('stats', $today);
    }

    #[Test]
    public function it_ignores_an_invalid_uri_filter()
    {
        $this->get(route('analytics', ['uri' => ['/test']]))
            ->assertOk()
            ->assertViewHas('uri', null)
            ->assertViewHas('stats', [
                [
                    'key' => 'Unique Users',
                    'value' => 1,
                ],
                [
                    'key' => 'Page Views',
                    'value' => 2,
                ],
            ]);
    }

    #[Test]
    public function it_can_view_sources()
    {
        $this->get(route('analytics', [
            'period' => '30_days',
            'uri' => '/test1',
        ]))
            ->assertSeeText('example.com')
            ->assertSee('<h3 class="text-lg font-medium leading-6 text-gray-900">Sources</h3>', false)
            ->assertSee('<a href="https://example.com" target="_blank" class="hover:underline">', $escaped = false);
    }

    #[Test]
    public function it_wont_show_sources_if_ignored()
    {
        config()->set('analytics.ignoredColumns', ['source']);
        $this->get(route('analytics', [
            'period' => '30_days',
            'uri' => '/test1',
        ]))
            ->assertViewHas('sources', collect())
            ->assertDontSee('<h3 class="text-lg font-medium leading-6 text-gray-900">Sources</h3>', false);
    }
}
