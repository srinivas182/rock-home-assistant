<?php

namespace App\Filament\Pages;

use App\Assistant\Access\AccessPolicy;
use App\Assistant\Access\Capability;
use App\Assistant\Settings\SettingsRepository;
use App\Models\AdminActivity;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Which question areas each role can use. Staff columns are RightAlly staff
 * permission flags: a staff member gets an area if any of their flags allows it.
 */
class AccessRules extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Access rules';

    protected string $view = 'filament.pages.access-rules';

    /** Staff permission flags shown as columns, with friendly names. */
    public const FLAG_COLUMNS = [
        'flag:financeView' => 'Finance',
        'flag:operationsView' => 'Operations',
        'flag:supportView' => 'Support',
        'flag:reportSales' => 'Sales reports',
        'flag:earningsView' => 'Earnings view',
        'flag:payoutsView' => 'Payouts view',
        'flag:agentView' => 'Agent view',
        'flag:marketingView' => 'Marketing',
    ];

    /** @var array<string, array<string, bool>> */
    public array $rules = [];

    public bool $downlineAllLevels = true;

    public bool $downlineEarnings = true;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageSettings();
    }

    public function mount(AccessPolicy $policy, SettingsRepository $settings): void
    {
        $matrix = $policy->rules();
        foreach (array_merge(['admin' => 'Admin'], self::FLAG_COLUMNS) as $subject => $_) {
            foreach (Capability::configurable() as $cap) {
                $this->rules[$subject][$cap->value] = (bool) ($matrix[$subject][$cap->value] ?? false);
            }
        }
        $this->downlineAllLevels = (bool) $settings->get('agents.downline_all_levels');
        $this->downlineEarnings = (bool) $settings->get('agents.downline_earnings_visible');
    }

    public function save(AccessPolicy $policy, SettingsRepository $settings): void
    {
        abort_unless(static::canAccess(), 403);
        $before = $policy->rules();
        foreach ($this->rules as $subject => $caps) {
            if ($subject !== 'admin' && ! array_key_exists($subject, self::FLAG_COLUMNS)) {
                continue;
            }
            foreach ($caps as $cap => $allowed) {
                if (Capability::tryFrom($cap) === null) {
                    continue;
                }
                $policy->save($subject, $cap, (bool) $allowed);
            }
        }
        $settings->set('agents.downline_all_levels', $this->downlineAllLevels);
        $settings->set('agents.downline_earnings_visible', $this->downlineEarnings);
        AdminActivity::record('access_rules.updated', null, ['before' => $before, 'after' => $this->rules]);

        Notification::make()->title('Access rules saved. They apply to the next question.')->success()->send();
    }

    public function capabilities(): array
    {
        return Capability::configurable();
    }

    public function columns(): array
    {
        return array_merge(['admin' => 'Admin'], self::FLAG_COLUMNS);
    }

    public function agentScope(): array
    {
        return [
            'dashboard' => 'Own KPIs', 'transactions' => 'Own only', 'agents' => 'Own downline', 'earnings' => 'Own only',
            'payouts' => 'Own only', 'leads' => 'Own tickets', 'open_questions' => 'Not available',
        ];
    }
}
