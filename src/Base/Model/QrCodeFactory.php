<?php
/**
 * Created by JetBrains AI Assistant
 * Date: 2025-09-11
 */
declare(strict_types=1);

namespace Urgent\Base\Model;

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Factory class for creating QrCode objects with the Endroid QrCode version the shop has installed
 */
class QrCodeFactory
{
    /**
     * Create a QrCode instance; the library defaults give UTF-8, low error correction, black on white
     *
     * @param string $data The data to encode in the QR code
     * @param int $size The size of the QR code
     * @return QrCode
     */
    public function create(string $data, int $size = 200): QrCode
    {
        // Version 6 takes the size in the constructor, older versions through a setter.
        if (!method_exists(QrCode::class, 'setSize')) {
            return new QrCode(data: $data, size: $size);
        }

        $qrCode = new QrCode($data);
        $qrCode->setSize($size);

        return $qrCode;
    }

    /**
     * Write QR code to string as SVG
     *
     * @param QrCode $qrCode
     * @return string
     */
    public function writeString(QrCode $qrCode): string
    {
        $writer = new SvgWriter();
        return $writer->write($qrCode)->getString();
    }
}
