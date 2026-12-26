(function (window, document) {
    'use strict';
    const trafficChartEl = document.getElementById('trafficChart');
    const pieChartEl = document.getElementById('pieChart');
    if (!trafficChartEl || !pieChartEl || typeof window.Chart === 'undefined' || !window.TRAFFIC_CHART_DATA) {
        return;
    }
    const trafficCtx = trafficChartEl.getContext('2d');
    const trafficChart = new Chart(trafficCtx, {
        type: 'line',
        data: {
            labels: window.TRAFFIC_CHART_DATA.labels,
            datasets: [{
                label: '上传流量 (MB)',
                data: window.TRAFFIC_CHART_DATA.upload,
                borderColor: '#0d9488',
                backgroundColor: 'rgba(13, 148, 136, 0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4
            }, {
                label: '下载流量 (MB)',
                data: window.TRAFFIC_CHART_DATA.download,
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                borderWidth: 2,
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'top',
                    labels: {
                        usePointStyle: true,
                        padding: 20
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0, 0, 0, 0.05)'
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });
    const pieCtx = pieChartEl.getContext('2d');
    const pieChart = new Chart(pieCtx, {
        type: 'doughnut',
        data: {
            labels: ['上传流量 (MB)', '下载/预览流量 (MB)'],
            datasets: [{
                data: window.TRAFFIC_CHART_DATA.total,
                backgroundColor: ['#0d9488', '#3b82f6'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '60%',
            plugins: {
                legend: {
                    position: 'bottom',
                    labels: {
                        usePointStyle: true,
                        padding: 20
                    }
                }
            }
        }
    });
    const daysSelect = document.querySelector('.traffic-days-select');
    if (daysSelect) {
        daysSelect.addEventListener('change', function () {
            window.location.href = '?days=' + encodeURIComponent(daysSelect.value);
        });
    }
})(window, document);
