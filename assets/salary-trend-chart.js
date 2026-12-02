(() => {
    const canvas = document.querySelector('[data-salary-trend]');
    if (!canvas) return;

    const status = document.querySelector('[data-salary-trend-status]');
    const setStatus = (message) => {
        if (status) status.textContent = message;
    };

    if (!window.Chart) {
        setStatus('The salary chart could not load. Check your internet connection and reload the dashboard.');
        return;
    }

    let sourceData;
    try {
        sourceData = JSON.parse(canvas.dataset.chart || '');
    } catch (error) {
        console.error('Could not read the weekly salary chart data.', error);
        setStatus('The salary chart data could not be read. Reload the dashboard or contact support.');
        return;
    }

    if (!Array.isArray(sourceData.labels) || !Array.isArray(sourceData.datasets)) {
        setStatus('The salary chart data is incomplete. Reload the dashboard or contact support.');
        return;
    }

    const currency = new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 2
    });
    const chartData = {
        labels: sourceData.labels,
        datasets: sourceData.datasets.map((dataset) => ({
            ...dataset,
            borderWidth: 2,
            pointStyle: 'circle',
            pointRadius: 3,
            pointHoverRadius: 8,
            pointHitRadius: 12,
            tension: 0.25
        }))
    };

    const chart = new Chart(canvas, {
        type: 'line',
        data: chartData,
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: {
                mode: 'nearest',
                intersect: false
            },
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        boxWidth: 8,
                        boxHeight: 8,
                        padding: 14
                    }
                },
                tooltip: {
                    callbacks: {
                        label(context) {
                            return `${context.dataset.label}: ${currency.format(context.parsed.y)}`;
                        }
                    }
                }
            },
            scales: {
                x: {
                    grid: { display: false },
                    ticks: { maxRotation: 0, autoSkip: true }
                },
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback(value) {
                            return `₱${Number(value).toLocaleString('en-PH', { maximumFractionDigits: 0 })}`;
                        }
                    }
                }
            }
        }
    });

})();
