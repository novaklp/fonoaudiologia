<?php

namespace App\Models;

use DateTimeInterface;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class PrivateMedia extends Media
{
    public function getUrl(string $conversionName = ''): string
    {
        if ($conversionName === '' && $this->model_type === (new LiquidacionClinica)->getMorphClass()) {
            return route('commissions.file', ['settlementId' => $this->model_id, 'mediaId' => $this->id]);
        }
        if ($conversionName === '' && $this->model_type === (new ReciboCobro)->getMorphClass()) {
            return route('receipts.file', ['receiptId' => $this->model_id, 'mediaId' => $this->id]);
        }
        if ($conversionName === '' && $this->model_type === (new CobroBancario)->getMorphClass()) {
            return route('collections.file', ['collectionId' => $this->model_id, 'mediaId' => $this->id]);
        }
        if ($conversionName === '' && $this->model_type === (new Factura)->getMorphClass()) {
            return route('invoices.file', ['invoiceId' => $this->model_id, 'mediaId' => $this->id]);
        }
        if ($conversionName !== '' || $this->model_type !== (new DocumentoPeriodo)->getMorphClass()) {
            throw new \LogicException('El archivo solo admite acceso privado a su original.');
        }
        $document = $this->model;

        return route('documents.file', ['patientId' => $document->doc_pac_id, 'documentId' => $document->doc_id]);
    }

    public function getTemporaryUrl(?DateTimeInterface $expiration = null, string $conversionName = '', array $options = []): string
    {
        throw new \LogicException('Usar la ruta autenticada del documento; no se generan enlaces públicos temporales.');
    }
}
