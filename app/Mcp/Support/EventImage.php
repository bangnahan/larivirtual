<?php

namespace App\Mcp\Support;

/**
 * Jenis gambar event yang bisa diunggah lewat tautan dari Claude. Folder dan batas
 * ukurannya mengikuti formulir event di panel admin.
 */
enum EventImage: string
{
    case Banner = 'banner';
    case EbibBackground = 'latar-ebib';
    case CertificateBackground = 'latar-sertifikat';
    case Addon = 'foto-addon';

    public function label(): string
    {
        return match ($this) {
            self::Banner => 'Banner event',
            self::EbibBackground => 'Latar E-BIB',
            self::CertificateBackground => 'Latar E-Sertifikat',
            self::Addon => 'Foto add-on',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::Banner => 'banner_path',
            self::EbibBackground => 'ebib_background_path',
            self::CertificateBackground => 'certificate_background_path',
            self::Addon => 'image_path',
        };
    }

    public function directory(): string
    {
        return match ($this) {
            self::Banner => 'events/banners',
            self::EbibBackground => 'events/ebib-backgrounds',
            self::CertificateBackground => 'events/certificate-backgrounds',
            self::Addon => 'events/addons',
        };
    }

    public function maxKilobytes(): int
    {
        return $this === self::Addon ? 2048 : 3072;
    }

    /**
     * Latar E-BIB dan sertifikat dicetak ke PDF, jadi dibatasi ke JPG dan PNG.
     *
     * @return list<string>
     */
    public function extensions(): array
    {
        return match ($this) {
            self::Banner, self::Addon => ['jpg', 'jpeg', 'png', 'webp'],
            self::EbibBackground, self::CertificateBackground => ['jpg', 'jpeg', 'png'],
        };
    }

    public function recommendation(): string
    {
        return match ($this) {
            self::Banner => 'Disarankan 1200 x 675 piksel (16:9).',
            self::EbibBackground => 'Disarankan 2480 x 1748 piksel (A5 mendatar).',
            self::CertificateBackground => 'Disarankan 2000 x 1414 piksel (A4 mendatar).',
            self::Addon => 'Disarankan foto persegi yang jelas.',
        };
    }
}
