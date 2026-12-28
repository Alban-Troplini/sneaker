<?php

namespace App\Enums;

/**
 * Permessi dell'app, uno per riga della tabella "Ruoli e permessi" delle specifiche.
 * Si assegnano al ruolo, mai al singolo utente.
 */
enum Permission: string
{
    case Sell = 'sales.create';
    case IssueDocuments = 'documents.issue';
    case ViewStock = 'stock.view';
    case TransferStock = 'stock.transfer';
    case HandleReturns = 'returns.create';
    case ReceiveGoods = 'goods.receive';
    case PrintLabels = 'labels.print';
    case AdjustStock = 'stock.adjust';
    case ManageCatalog = 'catalog.manage';
    case ViewCosts = 'costs.view';
    case ManageRatings = 'ratings.manage';
    case ViewAllReports = 'reports.all';
    case ManageSettings = 'settings.manage';
}
