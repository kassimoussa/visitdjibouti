<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Poi;
use App\Models\Reservation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\DB;

class ReservationController extends Controller
{
    /**
     * Display the main reservations management page
     */
    public function index()
    {
        return view('admin.reservations.index');
    }

    /**
     * Display the reservations dashboard
     */
    public function dashboard()
    {
        // Statistiques globales
        $globalStats = [
            'total_reservations' => Reservation::count(),
            'total_poi_reservations' => Reservation::forPois()->count(),
            'total_event_reservations' => Reservation::forEvents()->count(),
            'pending_reservations' => Reservation::where('status', 'pending')->count(),
            'confirmed_reservations' => Reservation::where('status', 'confirmed')->count(),
            'today_reservations' => Reservation::whereDate('reservation_date', today())->count(),
            'week_reservations' => Reservation::whereBetween('reservation_date', [now()->startOfWeek(), now()->endOfWeek()])->count(),
            'month_reservations' => Reservation::whereYear('reservation_date', now()->year)
                ->whereMonth('reservation_date', now()->month)
                ->count(),
            'total_people' => Reservation::where('status', '!=', 'cancelled')->sum('number_of_people'),
        ];

        // Top POIs les plus réservés
        $topPois = DB::table('reservations')
            ->select('reservable_id', DB::raw('COUNT(*) as reservations_count'))
            ->join('pois', 'reservations.reservable_id', '=', 'pois.id')
            ->join('poi_translations', function ($join) {
                $join->on('pois.id', '=', 'poi_translations.poi_id')
                    ->where('poi_translations.locale', '=', 'fr');
            })
            ->where('reservations.reservable_type', Poi::class)
            ->where('reservations.status', '!=', 'cancelled')
            ->groupBy('reservable_id')
            ->orderByDesc('reservations_count')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                $poi = Poi::with('translations')->find($item->reservable_id);

                if (! $poi) {
                    return null;
                }

                return [
                    'id' => $poi->id,
                    'name' => $poi->translation('fr')->name ?? 'Sans nom',
                    'slug' => $poi->slug,
                    'reservations_count' => $item->reservations_count,
                ];
            })
            ->filter()
            ->values();

        // Top Events les plus réservés
        $topEvents = DB::table('reservations')
            ->select('reservable_id', DB::raw('COUNT(*) as reservations_count'))
            ->join('events', 'reservations.reservable_id', '=', 'events.id')
            ->join('event_translations', function ($join) {
                $join->on('events.id', '=', 'event_translations.event_id')
                    ->where('event_translations.locale', '=', 'fr');
            })
            ->where('reservations.reservable_type', Event::class)
            ->where('reservations.status', '!=', 'cancelled')
            ->whereNull('events.deleted_at')
            ->groupBy('reservable_id')
            ->orderByDesc('reservations_count')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                $event = Event::with('translations')->find($item->reservable_id);

                if (! $event) {
                    return null;
                }

                return [
                    'id' => $event->id,
                    'name' => $event->translation('fr')->title ?? 'Sans nom',
                    'slug' => $event->slug,
                    'reservations_count' => $item->reservations_count,
                ];
            })
            ->filter()
            ->values();

        // Réservations récentes
        $recentReservations = Reservation::with(['reservable.translations', 'appUser'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        return view('admin.reservations.dashboard', compact(
            'globalStats',
            'topPois',
            'topEvents',
            'recentReservations'
        ));
    }

    /**
     * Export reservations (CSV or Excel)
     */
    public function export(Request $request): StreamedResponse
    {
        $format   = $request->get('format', 'csv');
        $status   = $request->get('status');
        $type     = $request->get('type');
        $dateFrom = $request->get('date_from');
        $dateTo   = $request->get('date_to');

        $reservations = Reservation::with(['reservable.translations', 'appUser'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($type === 'poi', fn ($q) => $q->forPois())
            ->when($type === 'event', fn ($q) => $q->forEvents())
            ->when($dateFrom, fn ($q) => $q->where('reservation_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->where('reservation_date', '<=', $dateTo))
            ->orderByDesc('reservation_date')
            ->get();

        return $format === 'excel'
            ? $this->exportExcel($reservations)
            : $this->exportCsv($reservations);
    }

    /**
     * Build the rows array shared by both exporters.
     */
    private function buildRows($reservations): array
    {
        $headers = [
            'N° Confirmation', 'Type', 'Contenu', 'Nom', 'Email',
            'Téléphone', 'Date réservation', 'Heure', 'Nb personnes',
            'Statut', 'Statut paiement', 'Montant (DJF)',
            'Exigences spéciales', 'Créé le',
        ];

        $rows = [$headers];

        foreach ($reservations as $res) {
            $type        = $res->reservable_type === Poi::class ? 'POI' : 'Événement';
            $contentName = '';
            if ($res->reservable) {
                $tr = $res->reservable->translation('fr');
                $contentName = $tr ? ($tr->name ?? $tr->title ?? '') : '';
            }

            $rows[] = [
                $res->confirmation_number ?? '',
                $type,
                $contentName,
                $res->user_name ?? '',
                $res->user_email ?? '',
                $res->user_phone ?? '',
                $res->reservation_date?->format('d/m/Y') ?? '',
                $res->reservation_time?->format('H:i') ?? '',
                $res->number_of_people ?? '',
                $res->status ?? '',
                $res->payment_status ?? '',
                $res->payment_amount ?? '',
                $res->special_requirements ?? '',
                $res->created_at->format('d/m/Y H:i'),
            ];
        }

        return $rows;
    }

    private function exportCsv($reservations): StreamedResponse
    {
        $filename = 'reservations_' . now()->format('Y-m-d_H-i') . '.csv';
        $rows     = $this->buildRows($reservations);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            // BOM UTF-8 pour Excel
            fputs($out, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function exportExcel($reservations): StreamedResponse
    {
        $filename = 'reservations_' . now()->format('Y-m-d_H-i') . '.xls';
        $rows     = $this->buildRows($reservations);

        return response()->streamDownload(function () use ($rows) {
            // SpreadsheetML (XML) — ouvert nativement par Excel sans bibliothèque
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
            echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"' . "\n";
            echo '  xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

            // Styles
            echo '<Styles>';
            echo '<Style ss:ID="h"><Font ss:Bold="1"/><Interior ss:Color="#1F4E79" ss:Pattern="Solid"/><Font ss:Bold="1" ss:Color="#FFFFFF"/></Style>';
            echo '<Style ss:ID="d"><Alignment ss:WrapText="1"/></Style>';
            echo '</Styles>';

            echo '<Worksheet ss:Name="Réservations"><Table>' . "\n";

            foreach ($rows as $i => $row) {
                $styleId = $i === 0 ? 'h' : 'd';
                echo '<Row>';
                foreach ($row as $cell) {
                    $escaped = htmlspecialchars((string) $cell, ENT_XML1, 'UTF-8');
                    echo "<Cell ss:StyleID=\"{$styleId}\"><Data ss:Type=\"String\">{$escaped}</Data></Cell>";
                }
                echo '</Row>' . "\n";
            }

            echo '</Table></Worksheet></Workbook>';
        }, $filename, [
            'Content-Type'        => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * Get reservation statistics for AJAX requests
     */
    public function stats(Request $request)
    {
        $period = $request->get('period', 'week'); // day, week, month, year

        $query = Reservation::query();

        switch ($period) {
            case 'day':
                $query->whereDate('reservation_date', today());
                break;
            case 'week':
                $query->whereBetween('reservation_date', [now()->startOfWeek(), now()->endOfWeek()]);
                break;
            case 'month':
                $query->whereYear('reservation_date', now()->year)
                    ->whereMonth('reservation_date', now()->month);
                break;
            case 'year':
                $query->whereYear('reservation_date', now()->year);
                break;
        }

        $stats = [
            'total' => $query->count(),
            'poi_reservations' => $query->clone()->forPois()->count(),
            'event_reservations' => $query->clone()->forEvents()->count(),
            'by_status' => $query->clone()
                ->select('status', DB::raw('COUNT(*) as count'))
                ->groupBy('status')
                ->pluck('count', 'status')
                ->toArray(),
        ];

        return response()->json($stats);
    }
}
