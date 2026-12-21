<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Models\MembershipTier;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),

            // --- TOMBOL DOWNLOAD DATA MEMBER ---
            Actions\Action::make('export_members')
                ->label('Download Data Member')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->modalHeading('Export Data Member (CSV)')
                ->modalDescription('Biarkan filter kosong untuk mengunduh SELURUH data member.')
                ->modalSubmitActionLabel('Download Sekarang')
                ->form([
                    Select::make('status')
                        ->label('Filter Status (Opsional)')
                        ->placeholder('Semua Status')
                        ->options([
                            'active' => 'Active Members',
                            'inactive' => 'Expired / Inactive',
                            'waiting_payment' => 'Waiting Payment',
                            'waiting_verification' => 'Waiting Verification',
                            'registered' => 'Registered (Baru Daftar)',
                            'banned' => 'Banned User',
                        ]),

                    Select::make('membership_type')
                        ->label('Filter Paket / Tier (Opsional)')
                        ->placeholder('Semua Paket')
                        ->options(fn() => MembershipTier::pluck('name', 'name')->toArray()),
                ])
                ->action(function (array $data) {
                    $fileName = 'wfied-members-' . now()->format('Y-m-d_His') . '.csv';

                    return response()->streamDownload(function () use ($data) {
                        $handle = fopen('php://output', 'w');

                        // UTF-8 BOM agar karakter terbaca rapi di Microsoft Excel
                        fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

                        // Header Kolom (Sesuai tabel users)
                        fputcsv($handle, [
                            'Member ID',
                            'Name',
                            'Email',
                            'Phone / WhatsApp',
                            'Organization',
                            'Membership Type',
                            'Status',
                            'Join Date',
                            'Expiry Date',
                            'Registered At',
                        ]);

                        // Query Data
                        $query = User::query()->latest();

                        if (!empty($data['status'])) {
                            $query->where('status', $data['status']);
                        }

                        if (!empty($data['membership_type'])) {
                            $query->where('membership_type', $data['membership_type']);
                        }

                        // Pakai cursor() agar ringan walau data ribuan
                        foreach ($query->cursor() as $user) {
                            // Tambah tab agar angka 0 di depan no HP tidak hilang di Excel
                            $phone = $user->phone ? "\t" . $user->phone : '-';

                            $expiry = '-';
                            if ($user->membership_type === 'VIP Lifetime') {
                                $expiry = 'LIFETIME';
                            } elseif ($user->expiry_date) {
                                $expiry = Carbon::parse($user->expiry_date)->format('Y-m-d');
                            }

                            fputcsv($handle, [
                                $user->member_id ?? '-',
                                $user->name,
                                $user->email,
                                $phone,
                                $user->organization ?? '-',
                                $user->membership_type ?? '-',
                                strtoupper($user->status ?? '-'),
                                $user->join_date ? Carbon::parse($user->join_date)->format('Y-m-d') : '-',
                                $expiry,
                                $user->created_at ? $user->created_at->format('Y-m-d H:i') : '-',
                            ]);
                        }

                        fclose($handle);
                    }, $fileName, [
                        'Content-Type' => 'text/csv; charset=UTF-8',
                    ]);
                }),
        ];
    }
}
