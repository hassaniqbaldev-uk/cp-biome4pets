<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ReportResource;
use App\Models\Report;
use App\Support\AdminFormatting;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

/**
 * The actionable queue of subscription upgrades a customer has requested but staff
 * have NOT yet actioned (in Loop). "Pending" = upgrade_requested_at set AND
 * upgrade_actioned_at null. Each row links to the report; staff action it in Loop,
 * then clear it with "Mark upgrade done" on the reports list. Mirrors
 * TestsAwaitingReportsTable.
 */
class PendingUpgradesTable extends BaseWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Pending Subscription Upgrades')
            ->description('Customers who requested a plan upgrade. Action in Loop, then mark done.')
            ->query(
                Report::query()
                    ->whereNotNull('upgrade_requested_at')
                    ->whereNull('upgrade_actioned_at')
                    ->with(['pet', 'client', 'upgradeTargetPlan'])
                    ->orderByDesc('upgrade_requested_at')
            )
            ->paginated([5, 10, 25])
            ->emptyStateHeading('No pending upgrades')
            ->emptyStateDescription('Upgrade requests from subscribers appear here.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                Tables\Columns\TextColumn::make('pet.name')
                    ->label('Pet')
                    ->weight('bold')
                    ->placeholder('—')
                    ->searchable(),

                Tables\Columns\TextColumn::make('client.name')
                    ->label('Owner')
                    ->placeholder('—')
                    ->searchable(),

                Tables\Columns\TextColumn::make('upgradeTargetPlan.name')
                    ->label('Target plan')
                    ->placeholder('—'),

                Tables\Columns\TextColumn::make('upgrade_requested_at')
                    ->label('Requested')
                    ->dateTime(AdminFormatting::DATE_TIME)
                    ->since()
                    ->sortable(),
            ])
            // Click a row to open the report editor.
            ->recordUrl(fn (Report $record): string => ReportResource::getUrl('edit', ['record' => $record->getKey()]));
    }
}
