<?php

namespace App\Http\Controllers;

use App\Models\ParkingArea;
use App\Models\ParkingTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the application dashboard.
     */
    public function index(Request $request): View
    {
        $today = Carbon::today('Asia/Jakarta');
        $now = Carbon::now('Asia/Jakarta');

        // Sapaan dinamis berdasarkan waktu WIB
        $hour = (int) $now->format('H');
        $greeting = match (true) {
            $hour >= 4 && $hour < 11  => 'Selamat pagi',
            $hour >= 11 && $hour < 15 => 'Selamat siang',
            $hour >= 15 && $hour < 18 => 'Selamat sore',
            default                   => 'Selamat malam',
        };

        // Format tanggal hari ini dalam bahasa Indonesia
        $todayDateFormatted = strtoupper($now->translatedFormat('l, d F Y'));

        // KPI 1: Mobil Terparkir
        $occupiedCars = ParkingTransaction::where('status', 'active')
            ->where('vehicle_type', 'car')
            ->count();
        $capacityCar = (int) ParkingArea::where('is_active', true)->sum('capacity_car');
        $carsToday = ParkingTransaction::where('vehicle_type', 'car')
            ->whereDate('check_in_at', $today)
            ->count();
        $carOccupancyRate = $capacityCar > 0 ? min(100, (int) round(($occupiedCars / $capacityCar) * 100)) : 0;

        // KPI 2: Motor Terparkir
        $occupiedMotorcycles = ParkingTransaction::where('status', 'active')
            ->where('vehicle_type', 'motorcycle')
            ->count();
        $capacityMotorcycle = (int) ParkingArea::where('is_active', true)->sum('capacity_motorcycle');
        $motorcyclesToday = ParkingTransaction::where('vehicle_type', 'motorcycle')
            ->whereDate('check_in_at', $today)
            ->count();
        $motorcycleOccupancyRate = $capacityMotorcycle > 0 ? min(100, (int) round(($occupiedMotorcycles / $capacityMotorcycle) * 100)) : 0;

        $yesterday = $today->copy()->subDay();

        // KPI 3: Transaksi Hari Ini
        $transactionsCompletedToday = ParkingTransaction::where('status', 'completed')
            ->whereDate('check_out_at', $today)
            ->count();
        $totalTransactionsToday = ParkingTransaction::whereDate('check_in_at', $today)->count();
        $displayedTransactions = $transactionsCompletedToday > 0 ? $transactionsCompletedToday : $totalTransactionsToday;

        $transactionsYesterday = ParkingTransaction::where('status', 'completed')
            ->whereDate('check_out_at', $yesterday)
            ->count();
        if ($transactionsYesterday > 0) {
            $trxDiffPct = round((($displayedTransactions - $transactionsYesterday) / $transactionsYesterday) * 100, 1);
            $transactionChangePercentage = ($trxDiffPct >= 0 ? '+' : '') . str_replace('.', ',', (string) $trxDiffPct) . '%';
        } elseif ($displayedTransactions > 0) {
            $transactionChangePercentage = '+' . $displayedTransactions . ' hari ini';
        } else {
            $transactionChangePercentage = '0%';
        }

        // KPI 4: Pendapatan Hari Ini
        $revenueToday = (int) ParkingTransaction::where('status', 'completed')
            ->whereDate('check_out_at', $today)
            ->sum('fee');
        $revenueYesterday = (int) ParkingTransaction::where('status', 'completed')
            ->whereDate('check_out_at', $yesterday)
            ->sum('fee');
        if ($revenueYesterday > 0) {
            $revDiffPct = round((($revenueToday - $revenueYesterday) / $revenueYesterday) * 100, 1);
            $revenueChangePercentage = ($revDiffPct >= 0 ? '+' : '') . str_replace('.', ',', (string) $revDiffPct) . '%';
        } elseif ($revenueToday > 0) {
            $revenueChangePercentage = '+100%';
        } else {
            $revenueChangePercentage = '0%';
        }

        $revenueTarget = 5500000; // Target Rp 5,5 jt
        $revenueTargetRate = $revenueTarget > 0 ? min(100, (int) round(($revenueToday / $revenueTarget) * 100)) : 0;

        if ($revenueToday >= 1000000) {
            $revenueDisplay = number_format($revenueToday / 1000000, 2, ',', '.') . ' jt';
        } else {
            $revenueDisplay = number_format($revenueToday, 0, ',', '.');
        }

        // Okupansi Area
        $areas = ParkingArea::where('is_active', true)->get();
        $areaOccupancies = $areas->map(function ($area, $index) {
            $occupied = $area->getOccupiedCarCount() + $area->getOccupiedMotorcycleCount();
            $total = $area->capacity_car + $area->capacity_motorcycle;
            $rate = $total > 0 ? min(100, (int) round(($occupied / $total) * 100)) : 0;

            // Palet warna zona sesuai Figma
            $palette = ['#173F2E', '#A7C43D', '#E9995E', '#3F7089'];
            $color = $palette[$index % count($palette)];

            return [
                'id'       => $area->id,
                'name'     => $area->name,
                'location' => $area->location,
                'occupied' => $occupied,
                'total'    => $total,
                'rate'     => $rate,
                'color'    => $color,
            ];
        });

        $totalAvailableSlots = $areas->sum(fn ($a) => $a->getAvailableCarSlots() + $a->getAvailableMotorcycleSlots());

        // Aktivitas Terbaru
        $recentTransactions = ParkingTransaction::with(['parkingArea', 'checkinUser'])
            ->latest('check_in_at')
            ->take(6)
            ->get();

        // Tren Kendaraan (6 interval waktu hari ini, data aktual dari database)
        $chartHours = ['06:00', '09:00', '12:00', '15:00', '18:00', '21:00'];
        $hourBuckets = [
            [0, 7],
            [8, 10],
            [11, 13],
            [14, 16],
            [17, 19],
            [20, 23],
        ];
        $checkInsHourly = [];
        $checkOutsHourly = [];

        foreach ($hourBuckets as [$startHour, $endHour]) {
            $bucketStart = $today->copy()->setTime($startHour, 0, 0)->utc();
            $bucketEnd = $today->copy()->setTime($endHour, 59, 59)->utc();

            $inCount = ParkingTransaction::whereBetween('check_in_at', [$bucketStart, $bucketEnd])->count();
            $outCount = ParkingTransaction::where('status', 'completed')
                ->whereBetween('check_out_at', [$bucketStart, $bucketEnd])
                ->count();

            $checkInsHourly[] = $inCount;
            $checkOutsHourly[] = $outCount;
        }

        return view('dashboard', compact(
            'greeting',
            'todayDateFormatted',
            'occupiedCars',
            'capacityCar',
            'carsToday',
            'carOccupancyRate',
            'occupiedMotorcycles',
            'capacityMotorcycle',
            'motorcyclesToday',
            'motorcycleOccupancyRate',
            'displayedTransactions',
            'transactionChangePercentage',
            'revenueDisplay',
            'revenueChangePercentage',
            'revenueTargetRate',
            'areaOccupancies',
            'totalAvailableSlots',
            'recentTransactions',
            'chartHours',
            'checkInsHourly',
            'checkOutsHourly'
        ));
    }
}
