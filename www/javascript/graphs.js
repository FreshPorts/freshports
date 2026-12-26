/*
 *  $Id: graphs.js,v 1.1 2008-10-10 19:44:15 dan Exp $
 *
 * Copyright (c) 2008 Wesley Shields <wxs@FreeBSD.org>
 *
 * This code uses jquery and flot to generate the graphs.
 * It executes a function from the dropdown choice, which
 * generates a request for a JSON object (generate_content.php)
 * Upon receiving the JSON object it uses flot to generate the
 * graph.
 */
(function drawGraphs(){
	// where to pull the JSON data from
	var DATASOURCE_URI = "generate_content.php?ds=";
	// common graph settings for "Top 10 X reports"
	var TOP10_GRAPH = function (data) {
		return {
			series: {
				bars: { show: true, align: "center" }
			},
			legend: { show: false },
			xaxis: {
				showTickLabels: "all",
				showMinorTicks: false,
				// build categorical labels for ticks
				// presumes series already sorted in datasource
				ticks: function () {
					var ret = [];
					for (var i = 0; i < data.length; i++) {
						ret.push([i, data[i].label]);
					}
					return ret;
				},
			}
		};
	};
	var graphs = {
		"top10committers()": {
			title: 'Top 10 Comitters',
			opts: TOP10_GRAPH
		},
		"top10committers_src()": {
			title: 'Top 10 Comitters - src',
			opts: TOP10_GRAPH
		},
		"top10committers_doc()": {
			title: 'Top 10 Comitters - doc',
			opts: TOP10_GRAPH
		},
		"top10committers_ports()": {
			title: 'Top 10 Comitters - ports',
			opts: TOP10_GRAPH
		},
		"portsByCategory()": {
			title: 'Top 10 Categories by Port Count',
			subtitle: '(Data is aggregated to commits per month)',
			opts: TOP10_GRAPH
		},
		"portCount()": {
			title: 'Port Count',
			subtitle: '(Data is aggregated to commits per month)',
			opts: {
				xaxis: { mode: "time", timeformat: "%Y-%m", timeBase: "milliseconds" }
			}
		},
		"commitsOverTimeByCommitter()": {
			title: 'Commits Over Time by Committer',
			subtitle: '(Data is aggregated to commits per month)',
			list: '<select multiple size="20" id="committers"></select><br><input type="button" value="Draw Graph!"/>',
			opts: function(data) {
				// populate the list of committers
				$.each(data, function(key) {
					$("#committers").append('<option value="' + key + '">' + key + '</option>');
				});

				// show the data for the selected committers
				// only the Draw Graph! button in #list, not every input on the page
				$("#list input").bind("click", function updateGraph() {
					var committerData = [];

					$("#committers :selected").each(function () {
						var key = $(this).attr("value");
						if (key && data[key])
							committerData.push(data[key]);
					});

					if (committerData.length > 0)
						$.plot($("#holder"), committerData,
							{
								series: {
									lines: { show: true }
								},
								xaxis:     { mode: "time", timeformat: "%Y-%m", timeBase: "milliseconds" },
								selection: { mode: "x" }
							}
						);
				});

				// this isn't valid as options, but draws an empty grid at least
				return data;
			}
		},
		"brokenPorts()": {
			title: 'Broken/Expired/Forbidden/New Ports',
			subtitle: '(Limited to last 90 days)',
			list: '<!--  filter list -->', // we add to this in opts()
			opts: function(data) {
				var options = {
					series: {
						lines: { show: true }
					},
					yaxis:  { min: 0 },
					xaxis:  { mode: "time", timeformat: "%b %e", timeBase: "milliseconds" }
				};

				// populate the list of filters
				var listContainer = $("#list");
				$.each(data, function(i, val) {
					val.color = i;
					listContainer.append('<label><input type="checkbox" name="' + val.label + '" checked="checked" />' + val.label + '</label><br>');
					++i;
				});

				// only show the selected series
				listContainer.find("input").click(function plotAccordingToChoices() {
					var series = [];

					listContainer.find("input:checked").each(function () {
						var key = $(this).attr("name");
						$.each(data, function(_, val) {
							if (val.label === key)
								series.push(val);
						});
					});

					if (series.length > 0)
						$.plot($("#holder"), series, options);
				});

				return options;
			}
		},
		"commitDelay()": {
			title: 'Time From Commit To FreshPorts',
			subtitle: '(For each day of the past year. Includes any wait between making a commit and pushing it.)',
			// this build of flot has no legend
			list: '<p><span style="color: #e69f00">&#9632;</span> 90% of commits<br>arrived within</p>' +
				'<p><span style="color: #0072b2">&#9632;</span> half of commits<br>arrived within</p>',
			opts: {
				// blue and orange, for colour-blind readers
				colors: ["#e69f00", "#0072b2"],
				series: {
					lines: { show: true }
				},
				xaxis: { mode: "time", timeformat: "%Y-%m", timeBase: "milliseconds" },
				yaxis: {
					// logarithmic: a day when FreshPorts was down is a thousand
					// times slower than usual, and would flatten the other days
					// "exact": the default rounds the bottom down to 0, which
					// leaves much of a logarithmic graph empty
					autoScale: "exact",
					showMinorTicks: false,
					transform: function (v) { return Math.log(Math.max(v, 0.1)); },
					inverseTransform: Math.exp,
					// in minutes
					ticks: [[1, "1 minute"], [2, "2 minutes"], [5, "5 minutes"], [10, "10 minutes"], [30, "30 minutes"],
						[60, "1 hour"], [360, "6 hours"], [1440, "1 day"], [10080, "1 week"]]
				}
			}
		},
		"commitsOverTime()": {
			title: 'Commits Over Time',
			subtitle: '(Click and drag around in the graph)',
			overview: true,
			opts: function(data) {
				var options = {
					series: {
						lines: { show: true }
					},
					xaxis: { mode: "time", timeformat: "%Y-%m", timeBase: "milliseconds" },
					selection: { mode: "x" }
				};

				// mini graph above the main graph
				var overview = $.plot($("#overview"), data, {
					series: {
						lines: { show: true, linewidth: 1 }
					},
					shadowSize: 0,
					xaxis: { ticks: [], mode: "time", timeBase: "milliseconds" },
					yaxis: { ticks: [], min: 0, max: 500 },
					selection: { mode: "x" }
				});

				// now connect the two
				var internalSelection = false;

				$("#holder").bind("selected", function (_, area) {
					// do the zooming
					plot = $.plot($("#holder"), data,
					$.extend(true, {}, options, {
						xaxis: { min: area.x1, max: area.x2 }
					}));

					if (internalSelection)
						return; // prevent eternal loop
					internalSelection = true;
					overview.setSelection(area);
					internalSelection = false;
				});

				$("#overview").bind("selected", function (_, area) {
					if (internalSelection)
						return;
					internalSelection = true;
					plot.setSelection(area);
					internalSelection = false;
				});

				return options;
			}
		}
	};

	function changeGraph() {
		// #graph-choice, not "select": the page header has other dropdowns
		// (language, text size), and $("select").val() returns the first one's value
		var fn = $("#graph-choice").val();
		var report = graphs[fn];
		if (!report) return;

		$("#title").html(["<h3>", report.title, "</h3>"].join(""));
		if (report.subtitle) $("#title").append(report.subtitle);
		// there's a delay while we wait for the data, hide the old controls until we have it
		$("#overview").hide();
		$("#list").hide();
		if (!report.opts) return;

		$("#holder").hide();
		$.getJSON(DATASOURCE_URI + fn, function(data) {
			// now we're about to draw the new graph, show the controls again if needed
			report.overview && $("#overview").show();
			report.list && $("#list").html(report.list).show();

			var opts = typeof report.opts === "function" ? report.opts(data) : report.opts;
			$.plot($("#holder").show(), data, opts);
		});
	}

	$(document).ready(function(){
		$("#graph-choice").change(changeGraph);
		// Render the first graph.
		changeGraph();
	});
})();