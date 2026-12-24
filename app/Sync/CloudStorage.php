<?php

namespace App\Sync;

/**
 * Cloud-Ablage einer Person (SG7). Der Zugriff gilt nur für den gewählten Zielordner dieser Person; ein Treiber für
 * OneDrive folgt, sobald EduKSX-Connectors ein Profil dafür hat.
 */
interface CloudStorage
{
    /**
     * Alles unter dem Zielordner, Ordner vor ihrem Inhalt.
     *
     * @return list<CloudItem>
     */
    public function list(): array;

    public function download(CloudItem $item, string $path): void;

    public function createFolder(string $path): CloudItem;

    /** @param  CloudItem|null  $previous  bekannter Stand; weicht er ab, wirft der Treiber CloudChanged */
    public function upload(string $path, string $file, ?CloudItem $previous): CloudItem;

    public function move(CloudItem $item, string $path): CloudItem;

    /** In den Papierkorb der Cloud, nie endgültig. */
    public function trash(CloudItem $item): void;
}
